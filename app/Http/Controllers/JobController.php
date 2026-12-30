<?php

namespace App\Http\Controllers;

use App\Models\AnalysisJob;
use App\Services\AnalysisPipeline;
use App\Services\Health;
use App\Support\Labels;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class JobController extends Controller
{
    public function index(Request $r, Health $health)
    {
        $f = $r->validate(['status' => ['nullable', Rule::in(array_keys(Labels::JOB_STATUS))]]);

        return view('jobs.index', ['f' => $f, 'health' => $health->all(), 'rows' => AnalysisJob::with('evidence.case', 'evidence.file', 'requester')->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->latest('id')->paginate(25)->withQueryString()]);
    }

    public function resume(Request $r, AnalysisJob $job, AnalysisPipeline $pipeline)
    {
        $this->allow($r, $job);
        $pipeline->resume($job);

        return back()->with('success', 'Proses dilanjutkan dari tahap yang gagal.');
    }

    public function cancel(Request $r, AnalysisJob $job, AnalysisPipeline $pipeline)
    {
        $this->allow($r, $job);
        $pipeline->cancel($job);

        return back()->with('success', 'Proses dibatalkan.');
    }

    private function allow(Request $r, AnalysisJob $job): void
    {
        abort_unless($r->user()->can('jobs.monitor') || $r->user()->can('examine', $job->evidence), 403);
    }
}
