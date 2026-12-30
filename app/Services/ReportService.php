<?php

namespace App\Services;

use App\Models\Evidence;
use App\Models\ForensicCase;
use App\Models\InstitutionSetting;
use App\Models\Report;
use App\Models\ReportTemplate;
use App\Models\User;
use App\Support\Format;
use App\Support\Labels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Exceptions\ActionError;

/** Alur laporan: draf, review, persetujuan reviewer, persetujuan pimpinan sekaligus penerbitan, dan pencabutan. */
class ReportService
{
    /** Bagian yang ditulis pemeriksa. Bagian hasil diambil langsung dari data pemeriksaan. */
    public const SECTIONS = [
        'latar_belakang' => ['BAB I', 'Latar belakang'], 'dasar_permohonan' => ['BAB I', 'Dasar permohonan'], 'tujuan' => ['BAB I', 'Tujuan pemeriksaan'], 'ruang_lingkup' => ['BAB I', 'Ruang lingkup'],
        'kondisi_penerimaan' => ['BAB II', 'Kondisi penerimaan'], 'prosedur' => ['BAB III', 'Prosedur'], 'keterbatasan_metode' => ['BAB III', 'Keterbatasan metode'],
        'temuan_pemeriksa' => ['BAB IV', 'Temuan pemeriksa'], 'interpretasi' => ['BAB V', 'Interpretasi hasil'], 'kesesuaian' => ['BAB V', 'Bukti teknis dan kesesuaian temuan'], 'belum_pasti' => ['BAB V', 'Temuan yang belum pasti'],
        'keterbatasan' => ['BAB V', 'Keterbatasan pemeriksaan'], 'kesimpulan_fakta' => ['BAB VI', 'Fakta teknis'], 'kesimpulan_ai' => ['BAB VI', 'Hasil AI yang telah divalidasi'],
        'kesimpulan_pemeriksa' => ['BAB VI', 'Interpretasi dan kesimpulan pemeriksa'], 'penutup' => ['BAB VII', 'Penutup'],
    ];

    public const REQUIRED = ['interpretasi', 'kesimpulan_fakta', 'kesimpulan_pemeriksa'];

    public function __construct(private Numbering $numbers, private Settings $settings, private Audit $audit, private Notifier $notify, private Pdf $pdf, private EvidenceVault $vault) {}

    public function create(ForensicCase $case, User $author, ?ReportTemplate $tpl = null): Report
    {
        if ($case->reports()->whereNotIn('status', ['dicabut'])->exists()) {
            throw new ActionError('Kasus ini sudah memiliki laporan yang aktif.');
        }
        $tpl ??= ReportTemplate::where('is_default', true)->first();
        $reg = $case->registration;
        $vars = ['{nomor_kasus}' => $case->case_number, '{nomor_registrasi}' => $reg->registration_number, '{pemohon}' => $case->applicant->full_name, '{institusi}' => $case->applicant->institution_name,
            '{tanggal_permohonan}' => Format::date($reg->submitted_at, false), '{jumlah_barang_bukti}' => (string) $case->evidences()->count(), '{tujuan}' => $case->purpose ?: 'memeriksa karakteristik teknis dan isi rekaman audio',
            '{jenis_pemeriksaan}' => mb_strtolower(Labels::get('EXAM_TYPE', $reg->examination_type))];
        $content = [];
        foreach (self::SECTIONS as $k => $_) {
            $content[$k] = strtr($tpl?->content[$k] ?? '', $vars);
        }

        return DB::transaction(function () use ($case, $author, $tpl, $content) {
            $r = Report::create(['report_number' => $this->numbers->next('RPT'), 'case_id' => $case->id, 'template_id' => $tpl?->id, 'content' => $content, 'created_by' => $author->id,
                'issue_place' => InstitutionSetting::current()->issue_place, 'signature_method' => $this->settings->get('signature_method')]);
            $this->audit->log('pembuatan_laporan', $r, after: ['nomor' => $r->report_number]);
            if (in_array($case->status, ['menunggu_pemeriksa', 'diterima'], true)) {
                $case->moveTo('pemeriksaan', 'Laporan mulai disusun', $author->id);
            }

            return $r;
        });
    }

    /** Laporan hanya dapat diajukan setelah pemeriksa menulis dan menyatakan bertanggung jawab atas kesimpulannya. */
    public function submit(Report $r, User $by): void
    {
        $this->expect($r, ['draf', 'revisi']);
        $empty = array_filter(self::REQUIRED, fn ($k) => mb_strlen(trim($r->content[$k] ?? '')) < 20);
        if ($empty) {
            throw new ActionError('Bagian berikut belum diisi secara memadai: '.implode(', ', array_map(fn ($k) => self::SECTIONS[$k][1], $empty)).'.');
        }
        if (! $r->conclusion_confirmed_at) {
            throw new ActionError('Pemeriksa harus menyatakan kesimpulan telah ditulis atau disetujuinya.');
        }
        foreach ($r->case->evidences as $e) {
            if ($e->transcription && ! $e->transcription->validated_at) {
                throw new ActionError("Transkripsi {$e->evidence_number} belum divalidasi pemeriksa.");
            }
        }
        DB::transaction(function () use ($r, $by) {
            $r->update(['status' => 'menunggu_review', 'submitted_at' => now()]);
            $r->notes()->whereNull('resolved_at')->update(['resolved_at' => now(), 'resolved_by' => $by->id]);
            $r->case->moveTo('menunggu_review', 'Laporan versi '.$r->version.' diajukan', $by->id);
            $this->audit->log('pengajuan_laporan', $r, after: ['versi' => $r->version]);
        });
        $this->notify->team($r->case, 'Laporan menunggu review', $r->report_number, route('reports.show', $r, false), 'reviewer');
    }

    public function review(Report $r, User $by, bool $approve, ?string $note): void
    {
        $this->expect($r, ['menunggu_review']);
        if ($r->created_by === $by->id) {
            throw new ActionError('Penyusun laporan tidak dapat meninjau laporannya sendiri.');
        }
        if (! $approve && ! trim((string) $note)) {
            throw new ActionError('Permintaan revisi harus disertai catatan.');
        }
        DB::transaction(function () use ($r, $by, $approve, $note) {
            $r->approvals()->create(['user_id' => $by->id, 'version' => $r->version, 'stage' => 'review', 'decision' => $approve ? 'disetujui' : 'revisi', 'note' => $note]);
            if ($approve) {
                $r->update(['status' => 'disetujui']);
                $r->case->moveTo('disetujui', 'Laporan disetujui reviewer', $by->id);
            } else {
                $this->sendBack($r, $by, $note);
            }
            $this->audit->log($approve ? 'persetujuan_review' : 'permintaan_revisi', $r, after: ['versi' => $r->version]);
        });
        if ($approve) {
            $this->notify->permission('reports.approve', 'Laporan menunggu persetujuan akhir', $r->report_number, route('reports.show', $r, false));
        }
        $this->notify->send([$r->author], $approve ? 'Laporan disetujui' : 'Permintaan revisi', $r->report_number.($note ? ": $note" : ''), route('reports.show', $r, false));
    }

    /** Persetujuan pimpinan; PDF final dibuat, di-hash, dan disimpan di transaksi yang sama. */
    public function publish(Report $r, User $by, ?string $note = null): void
    {
        $this->expect($r, ['disetujui']);
        $review = $r->approvals()->where(['stage' => 'review', 'version' => $r->version, 'decision' => 'disetujui'])->first();
        if (! $review) {
            throw new ActionError('Laporan belum disetujui reviewer.');
        }
        if ($r->created_by === $by->id) {
            throw new ActionError('Penyusun laporan tidak dapat memberi persetujuan akhir.');
        }
        foreach ($r->case->evidences()->whereNull('purged_at')->get() as $e) {
            if (! $this->vault->verify($e, 'sebelum penerbitan laporan')) {
                throw new ActionError("Hash {$e->evidence_number} tidak cocok. Laporan tidak dapat diterbitkan.");
            }
        }
        $path = "reports/{$r->uuid}/v{$r->version}-".now()->format('YmdHis').'.pdf';
        try {
            DB::transaction(function () use ($r, $by, $note, $path, $review) {
                $r->approvals()->create(['user_id' => $by->id, 'version' => $r->version, 'stage' => 'pimpinan', 'decision' => 'disetujui', 'note' => $note]);
                $r->fill(['status' => 'terbit', 'published_at' => now(), 'issue_date' => $r->issue_date ?? now()->toDateString()])->save();
                $this->sign($r, $r->author, 'pemeriksa');
                $this->sign($r, $review->user, 'reviewer');
                $this->sign($r, $by, 'pimpinan');
                $check = $r->verification()->firstOrCreate([], ['status' => 'valid']);
                $r->setRelation('verification', $check);
                $bytes = $this->build($r->fresh(), 'lengkap');
                Storage::put($path, $bytes);
                $v = $r->versions()->create(['version' => $r->version, 'stored_path' => $path, 'sha256' => hash('sha256', $bytes), 'size' => strlen($bytes), 'content' => $r->content, 'created_by' => $by->id]);
                $check->update(['report_version_id' => $v->id, 'status' => 'valid']);
                $r->case->update(['completed_at' => now(), 'results_released_at' => $r->case->results_released_at ?? now()]);
                $r->case->moveTo('selesai', 'Laporan '.$r->report_number.' diterbitkan', $by->id);
                $this->audit->log('penerbitan_laporan', $r, after: ['versi' => $r->version, 'sha256' => $v->sha256]);
            });
        } catch (\Throwable $e) {
            Storage::delete($path);
            throw $e;
        }
        $this->notify->team($r->case, 'Laporan diterbitkan', $r->report_number, route('reports.show', $r, false));
        $this->notify->applicant($r->case, 'Kasus selesai', "Laporan {$r->report_number} telah terbit dan dapat diunduh.");
    }

    /** Pimpinan mengembalikan laporan yang sudah lolos review. */
    public function reject(Report $r, User $by, string $note): void
    {
        $this->expect($r, ['disetujui']);
        DB::transaction(function () use ($r, $by, $note) {
            $r->approvals()->create(['user_id' => $by->id, 'version' => $r->version, 'stage' => 'pimpinan', 'decision' => 'revisi', 'note' => $note]);
            $this->sendBack($r, $by, $note);
            $this->audit->log('permintaan_revisi', $r, after: ['tahap' => 'pimpinan']);
        });
        $this->notify->send([$r->author], 'Permintaan revisi', "{$r->report_number}: $note", route('reports.show', $r, false));
    }

    public function revoke(Report $r, User $by, string $reason): void
    {
        $this->expect($r, ['terbit']);
        DB::transaction(function () use ($r, $by, $reason) {
            $r->update(['status' => 'dicabut', 'revoked_at' => now(), 'revoke_reason' => $reason]);
            $r->verification->update(['status' => 'dicabut']);
            $r->case->update(['results_released_at' => null, 'completed_at' => null]);
            $r->case->moveTo('pemeriksaan', 'Laporan '.$r->report_number.' dicabut', $by->id);
            $this->audit->log('pencabutan_laporan', $r, after: ['alasan' => $reason]);
        });
        $this->notify->team($r->case, 'Laporan dicabut', "{$r->report_number}: $reason");
        $this->notify->applicant($r->case, 'Laporan dicabut', "Laporan {$r->report_number} dicabut oleh instansi penerbit.");
    }

    /** @param 'lengkap'|'ringkas' $kind */
    public function build(Report $r, string $kind = 'lengkap'): string
    {
        $case = $r->case()->with(['applicant', 'registration', 'assignments.user', 'evidences.file', 'evidences.metadata'])->first();
        $final = in_array($r->status, ['terbit', 'dicabut'], true);
        $inst = InstitutionSetting::current();
        $data = ['report' => $r, 'case' => $case, 'inst' => $inst, 'final' => $final, 'c' => $r->content, 'items' => $case->evidences->map(fn ($e) => $this->evidenceData($e))->all(),
            'signatures' => $final ? $r->signatures()->where('version', $r->version)->get() : $this->previewSignatures($r), 'qr' => $final ? Qr::dataUri(route('verify.report', $r->verification)) : null,
            'stampSpace' => $this->settings->bool('show_stamp_space'), 'summary' => $kind === 'ringkas', 'img' => fn (?string $p) => $p && Storage::exists($p) ? 'data:'.(Storage::mimeType($p) ?: 'image/png').';base64,'.base64_encode(Storage::get($p)) : null];
        $parts = [['html' => view('pdf.report', $data)->render()]];
        if ($kind === 'lengkap') {
            $parts[] = ['html' => view('pdf.appendix', $data)->render(), 'landscape' => true];
        }

        return $this->pdf->render($parts, ['title' => $r->report_number, 'cover' => true, 'header' => "{$inst->name}   |   {$r->report_number}   |   ".strtoupper(Labels::get('CONFIDENTIALITY', $case->confidentiality)),
            'footer' => (string) $this->settings->get('report_footer'), 'watermark' => $r->status === 'dicabut' ? 'DICABUT' : ($final ? null : 'DRAF')]);
    }

    public function evidenceData(Evidence $e): array
    {
        $r = [];
        foreach (['metadata', 'waveform', 'spectrogram', 'noise', 'clipping', 'silence', 'continuity', 'manipulation', 'diarization'] as $m) {
            $r[$m] = $e->result($m);
        }

        return ['e' => $e, 'r' => $r, 'transcription' => $e->transcription, 'segments' => $e->transcription?->segments()->with('speaker')->get() ?? collect(), 'speakers' => $e->speakers()->with('segments')->get(),
            'findings' => $e->findings()->orderByRaw('start_time is null, start_time')->get(), 'annotations' => $e->annotations()->with(['user', 'validator'])->get(),
            'images' => $e->derivatives()->whereIn('type', ['waveform', 'spectrogram', 'mel'])->latest('id')->get()->unique('type')->keyBy('type'), 'custody' => $e->case->custodyLogs()->where(fn ($q) => $q->where('evidence_id', $e->id)->orWhereNull('evidence_id'))->orderBy('id')->get(),
            'jobs' => $e->jobs()->with(['parameters', 'requester'])->get(), 'hashes' => $e->hashes()->with('user')->get(), 'derived' => $e->derivatives()->whereIn('type', ['enhanced', 'segment'])->get()];
    }

    /** @return list<object> */
    private function previewSignatures(Report $r): array
    {
        $inst = InstitutionSetting::current();
        $rev = $r->case->assignments->firstWhere('role', 'reviewer')?->user;

        return [(object) ['role' => 'pemeriksa', 'name' => $r->author->name, 'position' => $r->author->position, 'method' => 'manual', 'image_path' => null],
            (object) ['role' => 'reviewer', 'name' => $rev?->name ?? '(reviewer)', 'position' => $rev?->position, 'method' => 'manual', 'image_path' => null],
            (object) ['role' => 'pimpinan', 'name' => $inst->leader_name ?? '(pimpinan)', 'position' => $inst->leader_position, 'method' => 'manual', 'image_path' => null]];
    }

    private function sign(Report $r, User $u, string $role): void
    {
        $image = $r->signature_method === 'image' && $this->settings->bool('signature_image_allowed') ? $u->signature_path : null;
        $r->signatures()->create(['user_id' => $u->id, 'version' => $r->version, 'role' => $role, 'name' => $u->name, 'position' => $u->position, 'method' => $image ? 'image' : 'manual', 'image_path' => $image, 'signed_at' => $image ? now() : null]);
    }

    private function sendBack(Report $r, User $by, string $note): void
    {
        $r->notes()->create(['case_id' => $r->case_id, 'user_id' => $by->id, 'note' => $note]);
        $r->update(['status' => 'revisi', 'version' => $r->version + 1, 'conclusion_confirmed_at' => null, 'conclusion_confirmed_by' => null]);
        $r->case->moveTo('revisi', 'Laporan perlu revisi', $by->id);
    }

    private function expect(Report $r, array $statuses): void
    {
        $r->refresh();
        if (! in_array($r->status, $statuses, true)) {
            throw new ActionError('Tindakan ini tidak sesuai dengan status laporan saat ini ('.Labels::get('REPORT_STATUS', $r->status).').');
        }
    }
}
