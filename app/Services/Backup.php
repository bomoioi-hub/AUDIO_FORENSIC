<?php

namespace App\Services;

use App\Exceptions\ActionError;
use App\Models\AuditLog;
use App\Models\BackupLog;
use App\Models\CustodyLog;
use App\Models\Evidence;
use App\Support\Format;
use FilesystemIterator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Process\Process;
use Throwable;
use ZipArchive;

/** Arsip berisi database (termasuk konfigurasi, metadata, audit), laporan, aset instansi, dan opsional barang bukti. */
class Backup
{
    private const ALWAYS = ['reports', 'institution', 'signatures', 'annotations'];

    public function __construct(private Settings $settings, private Audit $audit) {}

    public function create(?bool $withEvidence = null, string $kind = 'backup'): BackupLog
    {
        $withEvidence ??= $this->settings->bool('backup_evidence');
        $name = 'afai-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(6)).'.zip';
        $log = BackupLog::create(['operation' => $kind, 'status' => 'proses', 'file_name' => $name, 'includes_evidence' => $withEvidence, 'user_id' => auth()->id()]);
        Storage::makeDirectory('backups');
        $sql = Storage::path("backups/$name.sql");
        try {
            $this->dump($sql);
            $files = ['database.sql' => $sql];
            foreach ([...self::ALWAYS, ...($withEvidence ? ['evidence', 'work'] : [])] as $dir) {
                $files += $this->files($dir);
            }
            $manifest = ['application' => 'audio-forensic-ai', 'version' => config('afai.version'), 'created_at' => now()->toIso8601String(), 'includes_evidence' => $withEvidence,
                'evidence_count' => Evidence::count(), 'files' => array_map(fn ($p) => ['sha256' => hash_file('sha256', $p), 'size' => filesize($p)], $files)];
            $this->zip(Storage::path("backups/$name"), $files, $manifest);
            $log->update(['status' => 'berhasil', 'size' => Storage::size("backups/$name"), 'sha256' => hash_file('sha256', Storage::path("backups/$name")), 'details' => ['files' => count($files), 'encrypted' => (bool) config('afai.backup_password')]]);
            $this->audit->log('backup', $log, after: ['berkas' => $name, 'barang_bukti' => $withEvidence]);
            $this->prune();
        } catch (Throwable $e) {
            Storage::delete("backups/$name");
            $log->update(['status' => 'gagal', 'details' => ['error' => $e->getMessage()]]);
            $this->audit->log('backup', $log, status: 'gagal');
            throw $e;
        } finally {
            @unlink($sql);
        }

        return $log;
    }

    /** Daftarkan arsip dari komputer lain agar dapat diverifikasi dan dipulihkan di sini. Berkas sumber tidak diubah. */
    public function importArchive(string $source): BackupLog
    {
        if (! is_file($source) || ! preg_match('/^afai-[0-9]{8}-[0-9]{6}-[a-z0-9]{6}\.zip$/', $name = basename($source))) {
            throw new ActionError('Berkas tidak ditemukan atau bukan arsip cadangan aplikasi ini (afai-….zip).');
        }
        Storage::makeDirectory('backups');
        $dst = Storage::path("backups/$name");
        if (is_file($dst) ? hash_file('sha256', $source) !== hash_file('sha256', $dst) : ! copy($source, $dst)) {
            throw new ActionError('Arsip lain dengan nama yang sama sudah ada di folder cadangan, atau folder tidak dapat ditulis.');
        }
        $log = BackupLog::where('file_name', $name)->whereIn('operation', ['backup', 'pengaman'])->first();
        if ($log) {
            return $log;
        }
        $log = new BackupLog(['operation' => 'backup', 'status' => 'berhasil', 'file_name' => $name, 'size' => filesize($dst), 'sha256' => hash_file('sha256', $dst), 'details' => ['asal' => 'impor']]);
        $manifest = $this->verify($log); // arsip yang tidak utuh tidak didaftarkan
        $log->fill(['includes_evidence' => $manifest['includes_evidence']])->save();
        $this->audit->log('impor_cadangan', $log, after: ['berkas' => $name]);

        return $log;
    }

    /** Checksum arsip, lalu checksum setiap berkas di dalamnya. */
    public function verify(BackupLog $log): array
    {
        $path = Storage::path('backups/'.$log->file_name);
        if (! is_file($path)) {
            throw new ActionError('Berkas cadangan tidak ditemukan.');
        }
        if (hash_file('sha256', $path) !== $log->sha256) {
            throw new ActionError('Checksum arsip tidak cocok. Berkas cadangan rusak atau berubah.');
        }
        $zip = $this->open($path);
        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        if (($manifest['application'] ?? null) !== 'audio-forensic-ai') {
            throw new ActionError('Manifest cadangan tidak dapat dibaca. Periksa AFAI_BACKUP_PASSWORD.');
        }
        foreach ($manifest['files'] as $name => $meta) {
            $s = $zip->getStream($name);
            if (! $s) {
                throw new ActionError("Isi arsip tidak lengkap: $name");
            }
            $h = hash_init('sha256');
            hash_update_stream($h, $s);
            fclose($s);
            if (hash_final($h) !== $meta['sha256']) {
                throw new ActionError("Checksum isi arsip tidak cocok: $name");
            }
        }
        $zip->close();

        return $manifest;
    }

    /** Cadangan pengaman selalu dibuat lebih dahulu. Berkas barang bukti yang sudah ada tidak pernah ditimpa. */
    public function restore(BackupLog $log): array
    {
        $manifest = $this->verify($log);
        $user = auth()->user()?->only(['id', 'name']);
        $safety = $this->create(false, 'pengaman');
        $keep = BackupLog::all()->map->getAttributes()->all();
        $zip = $this->open(Storage::path('backups/'.$log->file_name));
        $sql = Storage::path('backups/restore-'.Str::random(8).'.sql');
        try {
            $this->extract($zip, 'database.sql', $sql);
            $this->import($sql);
            foreach (array_keys($manifest['files']) as $name) {
                $dir = strtok($name, '/');
                if ($name === 'database.sql' || str_contains($name, '..') || ! in_array($dir, [...self::ALWAYS, 'evidence', 'work'], true)) {
                    continue;
                }
                $dst = Storage::path($name);
                if (in_array($dir, ['evidence', 'work', 'reports'], true) && is_file($dst)) {
                    continue;
                }
                Storage::makeDirectory(dirname($name));
                $this->extract($zip, $name, $dst);
            }
        } finally {
            $zip->close();
            @unlink($sql);
        }
        Cache::flush();
        DB::table('jobs')->delete(); // antrean lama tidak lagi sesuai dengan data yang dipulihkan
        $ids = array_flip(DB::table('users')->pluck('id')->all());
        foreach ($keep as $row) { // riwayat cadangan setelah arsip dibuat tetap tercatat
            unset($row['id']);
            $row['user_id'] = isset($ids[$row['user_id']]) ? $row['user_id'] : null;
            DB::table('backup_logs')->updateOrInsert(['uuid' => $row['uuid']], $row);
        }
        $check = $this->integrity();
        $done = BackupLog::create(['operation' => 'restore', 'status' => $check['ok'] ? 'berhasil' : 'gagal', 'file_name' => $log->file_name, 'includes_evidence' => $manifest['includes_evidence'],
            'user_id' => $user && isset($ids[$user['id']]) ? $user['id'] : null, 'details' => $check + ['cadangan_pengaman' => $safety->file_name]]);
        $this->audit->log('restore', $done, after: $check, status: $check['ok'] ? 'berhasil' : 'gagal', actor: $user['name'] ?? null);

        return $check + ['safety' => $safety->file_name];
    }

    /** Pemeriksaan setelah pemulihan: hash seluruh barang bukti dan rantai catatan. */
    public function integrity(): array
    {
        $bad = [];
        $missing = [];
        $n = 0;
        foreach (Evidence::whereNull('purged_at')->with('file')->lazyById(100) as $e) {
            $n++;
            $p = Storage::path($e->file->stored_path);
            if (! is_file($p)) {
                $missing[] = $e->evidence_number;
            } elseif (hash_file('sha256', $p) !== $e->file->sha256) {
                $bad[] = $e->evidence_number;
            }
        }
        $c = CustodyLog::verifyChain();
        $a = AuditLog::verifyChain();

        return ['ok' => ! $bad && ! $missing && $c['valid'] && $a['valid'], 'barang_bukti_diperiksa' => $n, 'hash_tidak_cocok' => $bad, 'berkas_hilang' => $missing, 'rantai_custody' => $c['valid'], 'rantai_audit' => $a['valid']];
    }

    private function dump(string $path): void
    {
        [$args, $env] = $this->connection();
        $p = new Process([config('afai.mysqldump'), ...$args, '--single-transaction', '--skip-lock-tables', '--default-character-set=utf8mb4', '--result-file='.$path, config('database.connections.mysql.database')], env: $env, timeout: 3600);
        $p->run();
        if (! $p->isSuccessful() || ! is_file($path) || filesize($path) < 1000) {
            throw new ActionError('mysqldump gagal: '.mb_strimwidth(trim($p->getErrorOutput()) ?: 'program tidak ditemukan. Periksa AFAI_MYSQLDUMP.', 0, 300, '…'));
        }
    }

    private function import(string $path): void
    {
        [$args, $env] = $this->connection();
        $in = fopen($path, 'rb');
        $p = new Process([config('afai.mysql'), ...$args, '--default-character-set=utf8mb4', config('database.connections.mysql.database')], env: $env, input: $in, timeout: 3600);
        $p->run();
        fclose($in);
        DB::purge();
        if (! $p->isSuccessful()) {
            throw new ActionError('Impor database gagal: '.mb_strimwidth(trim($p->getErrorOutput()), 0, 300, '…'));
        }
    }

    /** Kata sandi dikirim lewat environment agar tidak terlihat di daftar proses. */
    private function connection(): array
    {
        $c = config('database.connections.mysql');

        return [['--host='.$c['host'], '--port='.$c['port'], '--user='.$c['username']], ['MYSQL_PWD' => (string) $c['password']]];
    }

    private function files(string $dir): array
    {
        $root = Storage::path('');
        if (! is_dir($root.$dir)) {
            return [];
        }
        $out = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.$dir, FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile() && ! $f->isLink()) {
                $out[str_replace('\\', '/', substr($f->getPathname(), strlen($root)))] = $f->getPathname();
            }
        }

        return $out;
    }

    private function zip(string $path, array $files, array $manifest): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new ActionError('Arsip cadangan tidak dapat dibuat.');
        }
        $pass = config('afai.backup_password');
        if ($pass) {
            $zip->setPassword($pass);
        }
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        foreach ($files as $name => $abs) {
            $zip->addFile($abs, $name);
        }
        if ($pass) {
            foreach (['manifest.json', ...array_keys($files)] as $name) {
                if (! $zip->setEncryptionName($name, ZipArchive::EM_AES_256)) {
                    throw new ActionError('Enkripsi arsip tidak didukung oleh ekstensi zip PHP ini.');
                }
            }
        }
        if (! $zip->close()) {
            throw new ActionError('Arsip cadangan gagal ditulis.');
        }
    }

    private function open(string $path): ZipArchive
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new ActionError('Arsip cadangan tidak dapat dibuka.');
        }
        if ($pass = config('afai.backup_password')) {
            $zip->setPassword($pass);
        }

        return $zip;
    }

    private function extract(ZipArchive $zip, string $name, string $dst): void
    {
        $in = $zip->getStream($name) ?: throw new ActionError("Tidak dapat membaca $name dari arsip.");
        $out = fopen($dst, 'wb') ?: throw new ActionError("Tidak dapat menulis $name.");
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
    }

    private function prune(): void
    {
        BackupLog::where(['operation' => 'backup', 'status' => 'berhasil'])->latest('id')->get()->slice($this->settings->int('backup_keep'))->each(function ($b) {
            Storage::delete('backups/'.$b->file_name);
            $b->update(['status' => 'dihapus']);
        });
    }

    public static function describe(BackupLog $b): string
    {
        return $b->size ? Format::bytes($b->size) : '-';
    }
}
