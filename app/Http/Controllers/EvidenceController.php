<?php

namespace App\Http\Controllers;

use App\Exceptions\ActionError;
use App\Models\AnalysisJob;
use App\Models\Evidence;
use App\Models\EvidenceDerivative;
use App\Models\TranscriptionWord;
use App\Services\Audit;
use App\Services\Custody;
use App\Services\EvidenceVault;
use App\Services\Exporter;
use App\Services\ReportService;
use App\Support\Labels;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class EvidenceController extends Controller
{
    /** Ekspor yang boleh diambil pemohon setelah hasil dirilis. */
    private const APPLICANT_EXPORTS = ['transkripsi-pdf', 'transkripsi-docx', 'transkripsi-xlsx', 'transkripsi-csv', 'transkripsi-txt', 'transkripsi-srt', 'transkripsi-vtt', 'metadata-pdf'];

    public function index(Request $r)
    {
        $f = $r->validate(['q' => 'nullable|string|max:100', 'integrity' => ['nullable', Rule::in(array_keys(Labels::INTEGRITY))]]);
        $q = $f['q'] ?? null;

        return view('evidence.index', ['f' => $f, 'rows' => Evidence::whereHas('case', fn ($c) => CaseController::visible($c, $r->user()))->with('file', 'case', 'pipeline')
            ->when($q, fn ($x) => $x->where(fn ($w) => $w->where('evidence_number', 'like', "%$q%")->orWhereHas('file', fn ($y) => $y->where('original_name', 'like', "%$q%")->orWhere('sha256', $q))->orWhereHas('case', fn ($c) => $c->where('case_number', 'like', "%$q%"))))
            ->when($f['integrity'] ?? null, fn ($x, $v) => $x->where('integrity_status', $v))->latest('id')->paginate(20)->withQueryString()]);
    }

    public function show(Request $r, Evidence $evidence, ReportService $reports)
    {
        if (! Gate::allows('view', $evidence)) {
            return $r->user() ? abort(403) : redirect()->route('status.form')->with('error', 'Hasil belum tersedia atau Anda perlu memasukkan kode akses.');
        }
        $staff = $r->user() && Gate::allows('staffView', $evidence);
        $d = $reports->evidenceData($evidence->load('file', 'case.applicant', 'case.registration', 'case.assignments.user', 'case.histories.user', 'case.reports', 'metadata'));

        // Kata per segmen dipakai tampilan per detik; dilewati untuk rekaman sangat panjang agar halaman tetap ringan.
        $words = $d['segments']->count() <= 4000 ? TranscriptionWord::whereIn('segment_id', $d['segments']->pluck('id'))->orderBy('id')->get(['segment_id', 'start_time', 'word'])->groupBy('segment_id')->map(fn ($g) => $g->map(fn ($w) => [(float) $w->start_time, $w->word])) : collect();

        return view('evidence.show', $d + ['staff' => $staff, 'words' => $words, 'can' => ['examine' => $staff && Gate::allows('examine', $evidence), 'validate' => $staff && Gate::allows('validateTranscript', $evidence), 'original' => $staff && Gate::allows('downloadOriginal', $evidence)],
            'region' => $staff ? $evidence->result('spectrogram_region') : null, 'exports' => $staff ? array_keys(Exporter::FORMATS) : self::APPLICANT_EXPORTS, 'active' => $evidence->jobs()->whereIn('status', ['queued', 'running'])->get()]);
    }

    /** Audio untuk pemutar: salinan kerja bila didukung peramban, selain itu audio kerja WAV. */
    public function stream(Evidence $evidence)
    {
        Gate::authorize('view', $evidence);
        $native = in_array($evidence->file->codec, ['mp3', 'aac', 'flac', 'opus', 'vorbis', 'pcm_s16le', 'pcm_s24le', 'pcm_f32le'], true);
        $d = $evidence->derivatives()->whereIn('type', $native ? ['working'] : ['speech'])->latest('id')->first() ?? $evidence->derivatives()->where('type', 'working')->latest('id')->first();
        abort_unless($d && Storage::exists($d->stored_path), 404, 'Audio belum siap diputar.');

        return $this->inline($d);
    }

    public function derivative(Request $r, Evidence $evidence, EvidenceDerivative $derivative, Custody $custody, Audit $audit)
    {
        Gate::authorize('view', $evidence);
        $image = str_starts_with($derivative->mime_type, 'image/');
        if (! $image || str_ends_with($derivative->type, '_region')) {
            abort_unless($r->user() && Gate::allows('staffView', $evidence), 403);
        }
        abort_unless(Storage::exists($derivative->stored_path), 404);
        if (! $r->boolean('unduh')) {
            return $this->inline($derivative);
        }
        if (! $image) {
            $custody->record($evidence->case, $evidence, 'pengunduhan', ['purpose' => $derivative->label, 'hash_after' => $derivative->sha256, 'notes' => 'Pengunduhan berkas turunan']);
        }
        $audit->log('pengunduhan_turunan', $evidence, after: ['berkas' => $derivative->label]);

        return response()->download(Storage::path($derivative->stored_path), $evidence->evidence_number.'-'.($image ? $derivative->type : 'TURUNAN-'.$derivative->type.'-'.substr($derivative->uuid, 0, 8)).'.'.pathinfo($derivative->stored_path, PATHINFO_EXTENSION));
    }

    public function original(Evidence $evidence, EvidenceVault $vault, Custody $custody, Audit $audit)
    {
        Gate::authorize('downloadOriginal', $evidence);
        if (! $vault->verify($evidence, 'sebelum pengunduhan')) {
            throw new ActionError('Hash barang bukti tidak cocok. Pengunduhan dihentikan.');
        }
        $custody->record($evidence->case, $evidence, 'pengunduhan', ['purpose' => 'Pengunduhan berkas asli', 'received_by' => auth()->user()->name]);
        $audit->log('pengunduhan_barang_bukti', $evidence);

        return response()->download(Storage::path($evidence->file->stored_path), $evidence->file->original_name, ['Content-Type' => 'application/octet-stream', 'X-Evidence-SHA256' => $evidence->file->sha256]);
    }

    public function export(Request $r, Evidence $evidence, string $format, Exporter $exporter, Audit $audit)
    {
        Gate::authorize('view', $evidence);
        $staff = $r->user() && Gate::allows('staffView', $evidence);
        abort_unless(isset(Exporter::FORMATS[$format]) && ($staff || in_array($format, self::APPLICANT_EXPORTS, true)), 404);
        [$body, $mime, $name] = $exporter->make($evidence, $format);
        $audit->log('ekspor', $evidence, after: ['format' => $format]);

        return response($body, 200, ['Content-Type' => $mime, 'Content-Disposition' => 'attachment; filename="'.$name.'"']);
    }

    public function verify(Evidence $evidence, EvidenceVault $vault)
    {
        Gate::authorize('verify', $evidence);
        $ok = $vault->verify($evidence, 'manual');

        return back()->with($ok ? 'success' : 'error', $ok ? 'SHA-256 dan SHA-512 cocok dengan nilai saat penerimaan.' : 'Hash TIDAK cocok atau berkas hilang. Hentikan pemeriksaan dan laporkan kepada administrator.');
    }

    public function hold(Request $r, Evidence $evidence, Custody $custody, Audit $audit)
    {
        Gate::authorize('staffView', $evidence);
        $d = $r->validate(['reason' => 'required|string|min:5|max:300']);
        $on = ! $evidence->legal_hold;
        $evidence->update(['legal_hold' => $on, 'legal_hold_reason' => $on ? $d['reason'] : null]);
        $custody->record($evidence->case, $evidence, 'penahanan', ['purpose' => ($on ? 'Penahanan hukum ditetapkan: ' : 'Penahanan hukum dicabut: ').$d['reason']]);
        $audit->log('penahanan_hukum', $evidence, after: ['aktif' => $on]);

        return back()->with('success', $on ? 'Penahanan hukum ditetapkan.' : 'Penahanan hukum dicabut.');
    }

    public function purge(Request $r, Evidence $evidence, EvidenceVault $vault)
    {
        $d = $r->validate(['reason' => 'required|string|min:10|max:300', 'confirm' => ['required', Rule::in([$evidence->evidence_number])], 'current_password' => 'required|current_password'], ['confirm.in' => 'Ketik nomor barang bukti persis seperti yang tertera.']);
        AnalysisJob::where('evidence_id', $evidence->id)->whereIn('status', ['queued', 'running'])->exists() && throw new ActionError('Masih ada proses yang berjalan untuk barang bukti ini.');
        $vault->purge($evidence, $d['reason']);

        return redirect()->route('cases.show', $evidence->case)->with('success', 'Isi barang bukti dihapus. Catatan dan hash tetap disimpan.');
    }

    /** Mendukung HTTP Range sehingga audio panjang dialirkan sebagian demi sebagian. */
    private function inline(EvidenceDerivative $d)
    {
        return response()->file(Storage::path($d->stored_path), ['Content-Type' => $d->mime_type === 'audio/x-wav' ? 'audio/wav' : $d->mime_type, 'Cache-Control' => 'private, max-age=600', 'Content-Disposition' => 'inline']);
    }
}
