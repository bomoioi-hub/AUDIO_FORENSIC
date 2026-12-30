<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\CaseController;
use App\Http\Controllers\Controller;
use App\Models\AnalysisJob;
use App\Models\Evidence;
use App\Models\ForensicCase;
use App\Services\AnalysisPipeline;
use App\Services\EvidenceVault;
use App\Services\Health;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StaffController extends Controller
{
    public function me(Request $r)
    {
        return $r->user()->only('uuid', 'name', 'email', 'position') + ['roles' => $r->user()->roles->pluck('name')];
    }

    public function health(Health $h)
    {
        Gate::authorize('dashboard.view');

        return collect($h->all())->map(fn ($s) => ['status' => $s['status'], 'latency_ms' => $s['latency']]);
    }

    public function cases(Request $r)
    {
        return CaseController::visible(ForensicCase::query(), $r->user())->latest('id')->paginate(min(100, max(1, $r->integer('per_page', 25))))->through(fn ($c) => $this->caseData($c));
    }

    public function case(ForensicCase $case)
    {
        Gate::authorize('view', $case);

        return $this->caseData($case) + ['applicant' => $case->applicant->only('full_name', 'institution_name'), 'evidences' => $case->evidences->map(fn ($e) => $this->evidenceData($e)), 'timeline' => $case->histories()->orderBy('id')->get(['from_status', 'to_status', 'note', 'created_at'])];
    }

    public function evidence(Evidence $evidence)
    {
        Gate::authorize('staffView', $evidence);

        return $this->evidenceData($evidence) + ['findings' => $evidence->findings()->get(['type', 'label', 'start_time', 'end_time', 'category', 'method', 'limitations', 'examiner_category', 'examiner_note'])];
    }

    public function transcription(Evidence $evidence)
    {
        Gate::authorize('staffView', $evidence);
        $t = $evidence->transcription ?? abort(404, 'Transkripsi belum tersedia.');

        return $t->only('uuid', 'engine', 'model', 'device', 'language', 'validated_at') + ['segments' => $t->segments()->with('speaker')->get()->map(fn ($s) => $s->only('id', 'start_time', 'end_time', 'kind', 'text', 'is_edited') + ['speaker' => $s->speaker?->label])];
    }

    public function analysis(Evidence $evidence, string $module)
    {
        Gate::authorize('staffView', $evidence);
        $r = $evidence->result($module) ?? abort(404, 'Hasil modul ini belum tersedia.');

        return $r->only('module', 'method', 'limitations', 'created_at', 'data');
    }

    public function custody(Evidence $evidence)
    {
        Gate::authorize('staffView', $evidence);

        return $evidence->custodyLogs()->orderBy('id')->get()->makeHidden(['id', 'case_id', 'evidence_id', 'user_id']);
    }

    public function verify(Evidence $evidence, EvidenceVault $vault)
    {
        Gate::authorize('verify', $evidence);

        return ['match' => $vault->verify($evidence, 'REST API'), 'sha256' => $evidence->file->sha256];
    }

    public function analyze(Evidence $evidence, AnalysisPipeline $pipeline)
    {
        Gate::authorize('examine', $evidence);

        return response()->json(['job_id' => $pipeline->start($evidence)->uuid], 202);
    }

    public function job(AnalysisJob $job)
    {
        Gate::authorize('staffView', $job->evidence);

        return $job->only('uuid', 'type', 'status', 'progress', 'stages', 'error_code', 'error_message', 'started_at', 'finished_at');
    }

    private function caseData(ForensicCase $c): array
    {
        return $c->only('uuid', 'case_number', 'title', 'status', 'priority', 'confidentiality', 'created_at');
    }

    private function evidenceData(Evidence $e): array
    {
        return $e->only('uuid', 'evidence_number', 'integrity_status') + ['file' => $e->file->only('original_name', 'size', 'duration', 'codec', 'sample_rate', 'channels', 'sha256', 'sha512'), 'processing' => $e->pipeline?->only('uuid', 'status', 'progress')];
    }
}
