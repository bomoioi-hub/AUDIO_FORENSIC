<?php

namespace Database\Seeders;

use App\Models\AudioAnnotation;
use App\Models\CaseAssignment;
use App\Models\ForensicCase;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Role;
use App\Models\User;
use App\Services\AnalysisPipeline;
use App\Services\Audit;
use App\Services\Custody;
use App\Services\EvidenceVault;
use App\Services\Health;
use App\Services\RegistrationService;
use App\Services\ReportService;
use App\Services\Settings;
use App\Services\UploadStore;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Data demonstrasi fiktif untuk pengembangan. Audionya suara sintetis pada folder sample-data. Hasil analisis
 * dihitung sungguhan oleh layanan Python; bila layanan mati, prosesnya dibiarkan di antrean dan tidak diisi angka karangan.
 */
class DemoSeeder extends Seeder
{
    private string $password;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Data demonstrasi tidak boleh dimasukkan ke lingkungan production.');
        }
        if (User::where('email', 'like', '%@demo.test')->exists()) {
            throw new RuntimeException('Data demonstrasi sudah ada.');
        }
        $this->call(DatabaseSeeder::class);
        $this->password = env('DEMO_PASSWORD') ?: 'Demo-'.Str::random(12).'7';
        $inst = InstitutionSetting::first() ?? new InstitutionSetting;
        if (! $inst->exists) {
            $inst->fill(['name' => 'Laboratorium Forensik Audio Contoh', 'address' => 'Jalan Contoh Nomor 1, Medan', 'email' => 'lab@demo.test', 'issue_place' => 'Medan', 'leader_name' => 'Pimpinan Contoh', 'leader_position' => 'Kepala Laboratorium'])->save();
        }
        foreach ([['Universitas Contoh Nusantara', 'perguruan_tinggi'], ['Dinas Contoh Kota', 'pemerintah'], ['PT Contoh Sejahtera', 'perusahaan']] as [$n, $t]) {
            Institution::firstOrCreate(['name' => $n], ['type' => $t]);
        }
        $u = [];
        foreach (['super' => ['Rina Pratama', 'super_admin', 'Administrator Sistem'], 'admin' => ['Dewi Lestari', 'admin', 'Petugas Registrasi'], 'pemeriksa' => ['Andi Wijaya', 'examiner', 'Pemeriksa Forensik Audio'], 'pemeriksa2' => ['Sari Utami', 'examiner', 'Pemeriksa Forensik Audio'],
            'reviewer' => ['Budi Santoso', 'reviewer', 'Reviewer Forensik'], 'pimpinan' => ['Pimpinan Contoh', 'leader', 'Kepala Laboratorium'], 'pemohon1' => ['Fulan Contoh', 'applicant', null], 'pemohon2' => ['Fulanah Contoh', 'applicant', null], 'pemohon3' => ['Tono Contoh', 'applicant', null]] as $k => [$name, $role, $pos]) {
            $u[$k] = User::create(['name' => $name, 'email' => "$k@demo.test", 'password' => $this->password, 'position' => $pos, 'is_active' => true]);
            $u[$k]->roles()->attach(Role::where('name', $role)->value('id'));
        }
        $cases = [
            ['pemohon1', 'Universitas Contoh Nusantara', 'Percakapan perubahan jadwal rapat', 'mengetahui isi percakapan dan jumlah pembicara', ['rapat-jadwal.mp3', 'wawancara.mp3']],
            ['pemohon2', 'Dinas Contoh Kota', 'Rekaman rapat yang diduga disunting', 'memeriksa ada tidaknya petunjuk diskontinuitas pada rekaman', ['rapat-disunting.wav', 'rapat-jadwal.mp3']],
            ['pemohon3', 'PT Contoh Sejahtera', 'Percakapan pesanan barang', 'memperoleh transkripsi percakapan', ['pesanan-barang.mp3', 'pesanan-barang-m4a.m4a']],
            ['pemohon1', 'Universitas Contoh Nusantara', 'Wawancara penelitian', 'memperoleh transkripsi wawancara', ['wawancara.mp3', 'wawancara-opus.opus']],
            ['pemohon3', 'PT Contoh Sejahtera', 'Pemeriksaan dua salinan rekaman', 'membandingkan karakteristik teknis dua salinan', ['pesanan-barang-m4a.m4a', 'wawancara-opus.opus']],
        ];
        $live = app(Health::class)->python()['status'] !== 'down';
        app(Settings::class)->put(['auto_process' => '0']);
        $made = [];
        foreach ($cases as $i => [$who, $org, $title, $purpose, $files]) {
            $uploads = collect($files)->map(fn ($f) => app(UploadStore::class)->direct('demo', new UploadedFile(base_path("sample-data/$f"), $f, test: true)));
            [$reg, $code] = app(RegistrationService::class)->register(['full_name' => $u[$who]->name, 'institution' => $org, 'examination_type' => 'lengkap', 'title' => $title, 'purpose' => $purpose, 'source' => 'Suara sintetis untuk demonstrasi', 'is_demo' => true], $uploads, $u[$who]);
            $case = $made[] = $reg->case;
            foreach (['utama' => $i % 2 ? 'pemeriksa2' : 'pemeriksa', 'reviewer' => 'reviewer'] as $role => $p) {
                CaseAssignment::create(['case_id' => $case->id, 'user_id' => $u[$p]->id, 'role' => $role, 'assigned_by' => $u['admin']->id]);
            }
            $this->command?->info("{$reg->registration_number}  kode akses $code  $title");
        }
        app(Settings::class)->put(['auto_process' => '1']);
        foreach ($made as $i => $case) {
            foreach ($case->evidences as $e) {
                if ($live && $i < 4) {
                    $this->process($e);
                } else {
                    app(AnalysisPipeline::class)->start($e);
                }
            }
        }
        if ($live) {
            $this->report($made[0]->fresh(), $u);
            $this->examine($made[1]->fresh(), $u['pemeriksa2']);
        }
        $this->command?->info("Seluruh akun contoh (…@demo.test) memakai kata sandi: {$this->password}");
        $this->command?->warn($live ? 'Kasus kelima dibiarkan di antrean agar proses dapat diamati.' : 'Layanan Python tidak aktif. Semua proses menunggu di antrean.');
    }

    private function process($e): void
    {
        $p = app(AnalysisPipeline::class);
        $job = $p->start($e);
        while (($d = $p->tick($job->refresh())) !== null) {
            usleep($d ? 400000 : 0);
        }
        $this->command?->line("  {$e->evidence_number}: {$job->refresh()->status}");
    }

    private function examine(ForensicCase $case, User $by): void
    {
        Auth::login($by);
        $e = $case->evidences->first();
        $e->findings()->whereNotNull('start_time')->limit(2)->get()->each(function ($f) use ($e, $by) {
            $f->update(['examiner_category' => 'expert', 'examiner_note' => 'Perubahan latar terdengar pada lokasi ini. Perlu perbandingan dengan rekaman pada perangkat asal.', 'reviewed_by' => $by->id, 'reviewed_at' => now()]);
            AudioAnnotation::create(['evidence_id' => $e->id, 'user_id' => $by->id, 'type' => 'penyambungan', 'start_time' => $f->start_time, 'end_time' => $f->end_time, 'description' => 'Latar suara berubah di antara dua jeda. Dicatat sebagai indikasi, bukan kesimpulan.']);
        });
        app(Custody::class)->record($case, $e, 'penyerahan', ['purpose' => 'Penyerahan media penyimpanan contoh', 'handed_by' => $case->applicant->full_name, 'received_by' => $by->name]);
        $case->moveTo('pemeriksaan', 'Pemeriksaan manual dimulai', $by->id);
        Auth::logout();
    }

    /** Koreksi seperti yang dilakukan pemeriksa, memakai naskah audio sintetis sebagai hasil mendengarkan. */
    private function correct($e, User $by): void
    {
        $truth = json_decode(file_get_contents(base_path('sample-data/ground-truth.json')), true)[$e->file->original_name]['segments'] ?? [];
        $segs = $e->transcription?->segments()->where('kind', 'speech')->orderBy('start_time')->get() ?? collect();
        foreach ($truth as $t) {
            $mine = $segs->filter(fn ($s) => ($m = ($s->start_time + $s->end_time) / 2) >= $t['start'] - 0.5 && $m < $t['end'] + 0.5)->values();
            $parts = $mine->count() === 1 ? [$t['text']] : preg_split('/(?<=[.?!])\s+/', $t['text']);
            if (count($parts) !== $mine->count()) {
                continue;
            }
            foreach ($mine as $i => $s) {
                if ($s->text !== $parts[$i]) {
                    $s->revisions()->create(['user_id' => $by->id, 'field' => 'teks', 'old_value' => $s->text, 'new_value' => $parts[$i], 'reason' => 'Dikoreksi setelah didengarkan']);
                    $s->update(['text' => $parts[$i], 'is_edited' => true]);
                }
            }
        }
    }

    private function report(ForensicCase $case, array $u): void
    {
        $s = app(ReportService::class);
        Auth::login($u['pemeriksa']);
        foreach ($case->evidences as $e) {
            app(EvidenceVault::class)->verify($e, 'manual');
            $this->correct($e, $u['pemeriksa']);
            $e->transcription?->update(['validated_at' => now(), 'validated_by' => $u['pemeriksa']->id]);
            app(Audit::class)->log('validasi_transkripsi', $e, after: ['koreksi' => $e->transcription?->segments()->where('is_edited', true)->count()]);
        }
        $r = $s->create($case, $u['pemeriksa']);
        $r->update(['content' => ['temuan_pemeriksa' => 'Isi bagian ini adalah contoh penulisan untuk data demonstrasi. Kedua rekaman memuat percakapan dua suara sintetis.', 'interpretasi' => 'Percakapan pada rekaman pertama membicarakan pemindahan jadwal rapat. Pembagian suara menjadi dua label konsisten dengan hasil mendengarkan.',
            'kesesuaian' => 'Pemisahan pembicara sejalan dengan hasil mendengarkan. Beberapa kata pada transkripsi otomatis keliru dan sudah dikoreksi.', 'belum_pasti' => 'Identitas pemilik suara tidak diperiksa dan tidak disimpulkan.',
            'kesimpulan_fakta' => 'Nilai hash kedua berkas sama dengan nilai saat penerimaan. Data teknis setiap berkas tercantum pada BAB IV.', 'kesimpulan_ai' => 'Transkripsi awal dihasilkan model, lalu dikoreksi dan divalidasi oleh pemeriksa contoh. Teks asli model tetap tersimpan.',
            'kesimpulan_pemeriksa' => 'Rekaman pertama memuat kesepakatan memindahkan rapat ke hari Kamis pukul sepuluh pagi. Laporan ini adalah data demonstrasi dan tidak menggambarkan kasus nyata.'] + $r->content, 'issue_date' => now(), 'conclusion_confirmed_at' => now(), 'conclusion_confirmed_by' => $u['pemeriksa']->id]);
        $s->submit($r, $u['pemeriksa']);
        Auth::login($u['reviewer']);
        $s->review($r, $u['reviewer'], true, 'Contoh persetujuan reviewer.');
        Auth::login($u['pimpinan']);
        $s->publish($r, $u['pimpinan']);
        Auth::logout();
        $this->command?->line("  Laporan {$r->report_number} diterbitkan.");
    }
}
