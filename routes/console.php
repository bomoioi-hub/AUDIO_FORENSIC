<?php

use App\Exceptions\ActionError;
use App\Models\Evidence;
use App\Models\User;
use App\Services\Audit;
use App\Services\Backup;
use App\Services\EvidenceVault;
use App\Services\Health;
use App\Services\Settings;
use App\Services\UploadStore;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Validation\Rules\Password;

Artisan::command('afai:health', function (Health $health) {
    $bad = 0;
    foreach ($health->record() as $name => $s) {
        $bad += $s['status'] === 'down' ? 1 : 0;
        $this->line(sprintf('%-10s %-9s %s', $name, strtoupper($s['status']), $s['message']));
    }

    return $bad ? 1 : 0;
})->purpose('Periksa Python, database, FFmpeg, penyimpanan, dan antrean');

Artisan::command('afai:backup {--evidence : Sertakan barang bukti}', function (Backup $backup) {
    $b = $backup->create($this->option('evidence') ? true : null);
    $this->info("Cadangan selesai: storage/app/private/backups/{$b->file_name}");
})->purpose('Buat cadangan');

Artisan::command('afai:restore {arsip : Lokasi berkas afai-….zip} {--force : Lewati pertanyaan konfirmasi}', function (Backup $backup) {
    try {
        $log = $backup->importArchive($this->argument('arsip'));
        $this->info("Arsip {$log->file_name} utuh.");
        if (! $this->option('force') && $this->ask('Database saat ini akan diganti dengan isi arsip. Cadangan pengaman dibuat lebih dahulu. Ketik PULIHKAN untuk melanjutkan') !== 'PULIHKAN') {
            $this->warn('Dibatalkan. Tidak ada yang diubah.');

            return 1;
        }
        $r = $backup->restore($log);
    } catch (ActionError $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $this->line(json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    return $r['ok'] ? 0 : 1;
})->purpose('Pulihkan arsip cadangan, termasuk arsip dari komputer lain');

Artisan::command('afai:integrity', function (Backup $backup) {
    $r = $backup->integrity();
    $this->line(json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    return $r['ok'] ? 0 : 1;
})->purpose('Periksa hash seluruh barang bukti dan rantai catatan');

Artisan::command('afai:retention', function (EvidenceVault $vault) {
    $due = Evidence::whereNull('purged_at')->whereDate('retention_until', '<', today())->with('case')->get();
    foreach ($due as $e) {
        $this->line("{$e->evidence_number}: ".($vault->purgeBlocker($e) ?? 'masa retensi habis, menunggu keputusan petugas berwenang'));
    }
    $this->info($due->count().' barang bukti melewati masa retensi. Tidak ada yang dihapus otomatis.');
})->purpose('Daftar barang bukti yang melewati masa retensi');

Artisan::command('afai:recover-admin', function (Audit $audit) {
    $this->warn('Prosedur ini hanya untuk administrator server yang kehilangan akses Super Admin.');
    $user = User::where('email', $this->ask('Email Super Admin'))->first();
    if (! $user?->hasRole('super_admin')) {
        $this->error('Akun Super Admin dengan email itu tidak ditemukan.');

        return 1;
    }
    $pass = $this->secret('Kata sandi baru');
    if ($pass !== $this->secret('Ulangi kata sandi baru') || validator(['p' => $pass], ['p' => ['required', Password::defaults()]])->fails()) {
        $this->error('Kata sandi tidak sama atau terlalu lemah (minimal 10 karakter, huruf dan angka).');

        return 1;
    }
    $user->forceFill(['password' => $pass, 'is_active' => true, 'two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();
    $audit->log('pemulihan_super_admin', $user);
    $this->info('Kata sandi diganti dan verifikasi dua langkah dinonaktifkan. Aktifkan kembali setelah masuk.');
})->purpose('Pulihkan akses Super Admin dari terminal server');

Schedule::command('afai:health')->everyFiveMinutes()->withoutOverlapping();
Schedule::call(fn (UploadStore $u) => $u->prune())->hourly();
Schedule::command('queue:prune-failed --hours=720')->daily();
Schedule::command('afai:backup')->dailyAt(rescue(fn () => app(Settings::class)->get('backup_time'), '01:00', false))->withoutOverlapping()
    ->when(function () {
        $s = app(Settings::class)->get('backup_schedule');

        return $s === 'daily' || ($s === 'weekly' && now()->isSunday());
    });
