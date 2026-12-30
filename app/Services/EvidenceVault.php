<?php

namespace App\Services;

use App\Exceptions\ActionError;
use App\Models\Evidence;
use App\Models\EvidenceDerivative;
use App\Models\ForensicCase;
use App\Models\UploadSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Penyimpanan barang bukti. Berkas asli ditulis sekali di evidence/, dijadikan hanya-baca, lalu hanya pernah dibaca.
 * Semua pemrosesan memakai salinan di work/<uuid barang bukti>/.
 */
class EvidenceVault
{
    public function __construct(private Custody $custody, private Numbering $numbers, private Settings $settings, private UploadStore $uploads) {}

    /** Harus dipanggil di dalam transaksi. */
    public function store(ForensicCase $case, UploadSession $u, string $uploader, string $institution, array $extra = []): Evidence
    {
        $tmp = $this->uploads->path($u);
        if ($u->status !== 'ready' || ! is_file($tmp)) {
            throw new ActionError('Unggahan tidak siap disimpan.');
        }
        $hash = $this->hash($tmp);
        $evidence = Evidence::create($extra + [
            'evidence_number' => $this->numbers->next('EV'), 'case_id' => $case->id, 'uploaded_by' => auth()->id(), 'uploader_name' => $uploader, 'uploader_institution' => $institution,
            'condition' => 'Berkas diterima melalui sistem, dapat dibaca, dan dapat didekode seluruhnya.', 'last_verified_at' => now(),
            'retention_until' => now()->addDays($this->settings->int('retention_days')),
        ]);
        $path = 'evidence/'.now()->format('Y/m').'/'.Str::uuid().'.bin';
        Storage::makeDirectory(dirname($path));
        $abs = Storage::path($path);
        if (! copy($tmp, $abs) || $this->hash($abs) !== $hash) {
            @unlink($abs);
            throw new ActionError('Barang bukti gagal disimpan secara utuh.');
        }
        @chmod($abs, 0440);
        $p = $u->probe;
        $evidence->file()->create([
            'original_name' => $u->original_name, 'stored_path' => $path, 'extension' => $p['extension'], 'mime_type' => $p['mime'], 'size' => $p['size'], 'duration' => $p['duration'],
            'sample_rate' => $p['sample_rate'], 'bit_depth' => $p['bit_depth'], 'channels' => $p['channels'], 'codec' => $p['codec'], 'container' => $p['container'], 'bitrate' => $p['bitrate'],
        ] + $hash);
        $evidence->hashes()->create(['context' => 'penerimaan', 'matched' => true, 'computed_by' => auth()->id()] + $hash);
        $u->update(['status' => 'used']);
        DB::afterCommit(fn () => $this->uploads->discard($u));

        $who = ['actor_name' => $uploader, 'actor_institution' => $institution];
        $this->custody->record($case, $evidence, 'upload', $who + ['purpose' => 'Pengunggahan barang bukti oleh pemohon', 'hash_before' => null, 'hash_after' => $hash['sha256']]);
        $this->custody->record($case, $evidence, 'penerimaan', ['purpose' => 'Penyimpanan berkas asli di ruang privat', 'handed_by' => $uploader, 'received_by' => 'Sistem', 'hash_before' => $hash['sha256'], 'hash_after' => $hash['sha256']]);

        return $evidence;
    }

    /** Hitung ulang hash berkas asli dan bandingkan dengan nilai saat penerimaan. */
    public function verify(Evidence $e, string $context): bool
    {
        $f = $e->file;
        if ($e->purged_at) {
            return false;
        }
        $path = Storage::path($f->stored_path);
        $now = is_file($path) ? $this->hash($path) : ['sha256' => null, 'sha512' => null];
        $ok = $now['sha256'] === $f->sha256 && $now['sha512'] === $f->sha512;
        $e->hashes()->create(['context' => $context, 'matched' => $ok, 'computed_by' => auth()->id()] + $now);
        $e->update(['integrity_status' => $ok ? 'verified' : ($now['sha256'] ? 'mismatch' : 'missing'), 'last_verified_at' => now()]);
        $this->custody->record($e->case, $e, 'verifikasi_hash', ['purpose' => "Verifikasi integritas ($context)", 'hash_before' => $f->sha256, 'hash_after' => $now['sha256'],
            'notes' => $ok ? 'SHA-256 dan SHA-512 cocok dengan nilai saat penerimaan.' : 'Nilai hash TIDAK cocok dengan nilai saat penerimaan.']);
        app(Audit::class)->log('verifikasi_hash', $e, after: ['konteks' => $context, 'cocok' => $ok], status: $ok ? 'berhasil' : 'gagal');

        return $ok;
    }

    /** Salinan kerja yang isinya identik dengan berkas asli. Dibuat sekali, dipakai ulang bila masih cocok. */
    public function workingCopy(Evidence $e): EvidenceDerivative
    {
        $old = $e->derivatives()->where('type', 'working')->latest('id')->first();
        if ($old && Storage::exists($old->stored_path) && hash_file('sha256', Storage::path($old->stored_path)) === $e->file->sha256) {
            return $old;
        }
        $path = "work/{$e->uuid}/".Str::uuid().'.'.$e->file->extension;
        Storage::makeDirectory(dirname($path));
        copy(Storage::path($e->file->stored_path), Storage::path($path));
        if (hash_file('sha256', Storage::path($path)) !== $e->file->sha256) {
            throw new ActionError('Salinan kerja tidak identik dengan barang bukti asli.');
        }
        $d = $this->derive($e, 'working', 'Salinan kerja', $path, ['method' => 'Penyalinan bit demi bit', 'mime_type' => $e->file->mime_type, 'duration' => $e->file->duration]);
        $this->custody->record($e->case, $e, 'salinan_kerja', ['purpose' => 'Pemrosesan tanpa menyentuh berkas asli', 'hash_after' => $d->sha256]);

        return $d;
    }

    /** Daftarkan berkas yang sudah ada di folder kerja sebagai turunan dengan hash sendiri. */
    public function derive(Evidence $e, string $type, string $label, string $path, array $data = []): EvidenceDerivative
    {
        // Periksa jalur sebelum menyentuh disk; is_file hanya dijalankan untuk jalur yang lolos.
        if (! str_starts_with($path, "work/{$e->uuid}/") || str_contains($path, '..') || ! is_file($abs = Storage::path($path))) {
            throw new ActionError('Berkas turunan tidak ditemukan.');
        }

        return $e->derivatives()->create($data + ['type' => $type, 'label' => $label, 'stored_path' => $path, 'mime_type' => str_ends_with($path, '.png') ? 'image/png' : 'audio/wav',
            'size' => filesize($abs), 'sha256' => hash_file('sha256', $abs), 'source_sha256' => $e->file->sha256, 'created_by' => auth()->id()]);
    }

    /** Hapus isi berkas asli dan turunannya; catatan, hash, dan chain of custody tetap ada. */
    public function purge(Evidence $e, string $reason): void
    {
        if ($why = $this->purgeBlocker($e)) {
            throw new ActionError($why);
        }
        $this->custody->record($e->case, $e, 'penghapusan', ['purpose' => $reason, 'hash_after' => null, 'notes' => 'Isi berkas asli dan turunan dihapus. Catatan, hash, dan riwayat tetap disimpan.']);
        $e->update(['integrity_status' => 'purged', 'purged_at' => now(), 'purged_by' => auth()->id()]);
        @chmod(Storage::path($e->file->stored_path), 0640);
        Storage::delete($e->file->stored_path);
        Storage::deleteDirectory("work/{$e->uuid}");
        app(Audit::class)->log('penghapusan_barang_bukti', $e, after: ['alasan' => $reason]);
    }

    public function purgeBlocker(Evidence $e): ?string
    {
        return match (true) {
            (bool) $e->purged_at => 'Isi barang bukti ini sudah dihapus.',
            $e->legal_hold => 'Barang bukti berada dalam penahanan hukum.',
            ! in_array($e->case->status, ['diarsipkan', 'ditolak'], true) => 'Kasus masih berjalan. Arsipkan kasus terlebih dahulu.',
            $e->retention_until?->isFuture() => 'Masa retensi berlaku sampai '.$e->retention_until->format('d-m-Y').'.',
            default => null,
        };
    }

    /** @return array{sha256: string, sha512: string} */
    private function hash(string $path): array
    {
        $a = hash_init('sha256');
        $b = hash_init('sha512');
        $f = fopen($path, 'rb');
        while (! feof($f)) {
            $block = fread($f, 1048576);
            hash_update($a, $block);
            hash_update($b, $block);
        }
        fclose($f);

        return ['sha256' => hash_final($a), 'sha512' => hash_final($b)];
    }
}
