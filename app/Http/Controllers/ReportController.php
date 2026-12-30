<?php

namespace App\Http\Controllers;

use App\Models\ForensicCase;
use App\Models\Report;
use App\Models\ReportTemplate;
use App\Services\Assistant;
use App\Services\Audit;
use App\Services\Custody;
use App\Services\Exporter;
use App\Services\ReportService;
use App\Services\Settings;
use App\Support\Labels;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function __construct(private ReportService $service, private Audit $audit) {}

    public function index(Request $r)
    {
        $f = $r->validate(['status' => ['nullable', Rule::in(array_keys(Labels::REPORT_STATUS))]]);
        $u = $r->user();

        return view('reports.index', ['f' => $f, 'rows' => Report::with('case.applicant', 'author')->where(fn ($q) => $q->whereHas('case', fn ($c) => CaseController::visible($c, $u))->when($u->hasPermission('reports.view_approved'), fn ($x) => $x->orWhereIn('status', ['disetujui', 'terbit', 'dicabut'])))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->latest('id')->paginate(20)->withQueryString()]);
    }

    public function store(Request $r, ForensicCase $case)
    {
        Gate::authorize('examine', $case);
        abort_unless($r->user()->can('reports.create'), 403);
        $d = $r->validate(['template_id' => 'nullable|integer|exists:report_templates,id']);

        return redirect()->route('reports.show', $this->service->create($case, $r->user(), isset($d['template_id']) ? ReportTemplate::find($d['template_id']) : null))->with('success', 'Draf laporan dibuat.');
    }

    public function show(Report $report, Assistant $assistant, Settings $s)
    {
        Gate::authorize('view', $report);
        $report->load('case.applicant', 'case.evidences.file', 'author', 'approvals.user', 'notes.user', 'versions', 'signatures', 'verification');

        return view('reports.show', ['report' => $report, 'imageAllowed' => $s->bool('signature_image_allowed'), 'draft' => Gate::allows('edit', $report) ? $report->case->evidences->mapWithKeys(fn ($e) => [$e->evidence_number => $assistant->run($e, 'draf')['items']]) : collect()]);
    }

    public function update(Request $r, Report $report)
    {
        Gate::authorize('edit', $report);
        $d = $r->validate(['content' => 'required|array', 'content.*' => 'nullable|string|max:20000', 'issue_place' => 'nullable|string|max:100', 'issue_date' => 'nullable|date', 'signature_method' => 'required|in:manual,image', 'confirm' => 'nullable|boolean']);
        $content = array_map(fn ($v) => (string) $v, array_intersect_key($d['content'], ReportService::SECTIONS)) + $report->content;
        $ok = $r->boolean('confirm');
        $report->update(['content' => $content, 'issue_place' => $d['issue_place'] ?? null, 'issue_date' => $d['issue_date'] ?? null, 'signature_method' => $d['signature_method'], 'conclusion_confirmed_at' => $ok ? now() : null, 'conclusion_confirmed_by' => $ok ? $r->user()->id : null]);
        $this->audit->log('perubahan_laporan', $report, after: ['versi' => $report->version, 'kesimpulan_disetujui' => $ok]);

        return back()->with('success', 'Draf laporan disimpan.');
    }

    public function preview(Report $report, string $kind)
    {
        Gate::authorize('view', $report);
        set_time_limit(300);

        return response($this->service->build($report, $kind), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$report->report_number.'-'.$kind.'.pdf"']);
    }

    public function docx(Report $report, Exporter $exporter)
    {
        Gate::authorize('view', $report);

        return response($exporter->reportDocx($report), 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'Content-Disposition' => 'attachment; filename="'.$report->report_number.'-draf.docx"']);
    }

    public function submit(Request $r, Report $report)
    {
        Gate::authorize('edit', $report);
        $this->service->submit($report, $r->user());

        return back()->with('success', 'Laporan diajukan untuk ditinjau.');
    }

    public function review(Request $r, Report $report)
    {
        Gate::authorize('review', $report);
        $d = $r->validate(['decision' => 'required|in:setuju,revisi', 'note' => 'nullable|required_if:decision,revisi|string|max:3000']);
        $this->service->review($report, $r->user(), $d['decision'] === 'setuju', $d['note'] ?? null);

        return back()->with('success', $d['decision'] === 'setuju' ? 'Laporan disetujui dan diteruskan ke pimpinan.' : 'Permintaan revisi dikirim.');
    }

    public function publish(Request $r, Report $report)
    {
        Gate::authorize('approve', $report);
        $d = $r->validate(['decision' => 'required|in:setuju,revisi', 'note' => 'nullable|required_if:decision,revisi|string|max:3000']);
        if ($d['decision'] === 'revisi') {
            $this->service->reject($report, $r->user(), $d['note']);

            return redirect()->route('reports.index')->with('success', 'Laporan dikembalikan untuk revisi.');
        }
        set_time_limit(300);
        $this->service->publish($report, $r->user(), $d['note'] ?? null);

        return back()->with('success', 'Laporan diterbitkan.');
    }

    public function revoke(Request $r, Report $report)
    {
        Gate::authorize('revoke', $report);
        $this->service->revoke($report, $r->user(), $r->validate(['reason' => 'required|string|min:10|max:500'])['reason']);

        return back()->with('success', 'Laporan dicabut. Halaman verifikasi kini menampilkan status dicabut.');
    }

    /** Berkas PDF final apa adanya, sehingga hash-nya selalu sama dengan yang tercatat. */
    public function download(Report $report, Custody $custody)
    {
        abort_unless(Gate::allows('download', $report), auth()->check() ? 403 : 404);
        $v = $report->finalVersion() ?? abort(404);
        abort_unless(Storage::exists($v->stored_path), 404);
        $reg = $report->case->registration->registration_number;
        $this->audit->log('pengunduhan_laporan', $report, after: ['versi' => $v->version], actor: auth()->user()?->name ?? "Pemohon $reg");
        $custody->record($report->case, null, 'pengunduhan', ['purpose' => 'Pengunduhan laporan '.$report->report_number, 'actor_name' => auth()->user()?->name ?? $report->case->applicant->full_name]);

        return Storage::download($v->stored_path, $report->report_number.'-v'.$v->version.'.pdf', ['Content-Type' => 'application/pdf']);
    }
}
