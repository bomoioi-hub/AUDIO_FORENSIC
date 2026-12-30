<?php

namespace App\Jobs;

use App\Models\AnalysisJob;
use App\Services\AnalysisPipeline;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

class AdvanceAnalysis implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 1800;

    public function __construct(public int $analysisJobId) {}

    public function handle(AnalysisPipeline $pipeline): void
    {
        $lock = Cache::lock('analisis:'.$this->analysisJobId, 1800);
        if (! $lock->get()) {
            return; // tick lain untuk pekerjaan yang sama sedang berjalan dan akan menjadwalkan kelanjutannya
        }
        try {
            $job = AnalysisJob::find($this->analysisJobId);
            $delay = $job ? $pipeline->tick($job) : null;
        } finally {
            $lock->release();
        }
        if ($delay !== null) {
            self::dispatch($this->analysisJobId)->delay($delay);
        }
    }

    public function failed(?Throwable $e): void
    {
        if ($job = AnalysisJob::find($this->analysisJobId)) {
            app(AnalysisPipeline::class)->abort($job, 'Worker antrean berhenti saat memproses. Gunakan tombol Lanjutkan.');
        }
    }
}
