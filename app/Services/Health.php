<?php

namespace App\Services;

use App\Models\ServiceHealthLog;
use App\Support\Format;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Throwable;

class Health
{
    public function __construct(private AiClient $ai) {}

    /** @return array<string, array{status: string, message: string, latency: ?int}> */
    public function all(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget('afai.health');
        }

        return Cache::remember('afai.health', 30, fn () => ['python' => $this->python(), 'database' => $this->database(), 'ffmpeg' => $this->ffmpeg(), 'storage' => $this->storage(), 'queue' => $this->queue()]);
    }

    public function record(): array
    {
        $all = $this->all(true);
        foreach ($all as $name => $s) {
            ServiceHealthLog::create(['service' => $name, 'status' => $s['status'], 'latency_ms' => $s['latency'], 'message' => mb_strimwidth($s['message'], 0, 290, '…')]);
        }

        return $all;
    }

    public function python(): array
    {
        return $this->timed(function () {
            $h = $this->ai->health();

            return [$h['status'], ($h['status'] === 'ok' ? '' : 'FFmpeg atau folder kerja tidak dapat diakses oleh layanan Python. ').'Versi '.$h['version'].'. '.($h['diarization']['note'] ?? 'Model diarization siap.')];
        });
    }

    public function database(): array
    {
        return $this->timed(fn () => ['ok', (string) DB::selectOne('select version() as v')->v]);
    }

    public function ffmpeg(): array
    {
        return $this->timed(function () {
            foreach (['ffmpeg', 'ffprobe'] as $bin) {
                $p = new Process([config("afai.$bin"), '-version'], timeout: 10);
                $p->run();
                if (! $p->isSuccessful()) {
                    return ['down', "$bin tidak dapat dijalankan. Periksa PATH atau AFAI_".strtoupper($bin).'.'];
                }
                $out = strtok($p->getOutput(), "\n");
            }

            return ['ok', trim($out)];
        });
    }

    public function storage(): array
    {
        return $this->timed(function () {
            Storage::put('health.tmp', 'ok');
            $ok = Storage::get('health.tmp') === 'ok';
            Storage::delete('health.tmp');
            $free = disk_free_space(Storage::path(''));

            return [! $ok ? 'down' : ($free < 2 * 1024 ** 3 ? 'degraded' : 'ok'), 'Ruang kosong '.Format::bytes($free)];
        });
    }

    /** Pekerjaan yang jatuh tempo lebih dari dua menit menandakan worker tidak berjalan. */
    public function queue(): array
    {
        return $this->timed(function () {
            $late = DB::table('jobs')->whereNull('reserved_at')->where('available_at', '<', now()->subMinutes(2)->timestamp)->count();

            return $late ? ['down', "$late pekerjaan tertahan. Pastikan start-queue.bat sedang berjalan."] : ['ok', DB::table('jobs')->count().' pekerjaan di antrean'];
        });
    }

    private function timed(callable $fn): array
    {
        $t = microtime(true);
        try {
            [$status, $message] = $fn();
        } catch (Throwable $e) {
            [$status, $message] = ['down', $e->getMessage()];
        }

        return ['status' => $status, 'message' => $message, 'latency' => (int) round((microtime(true) - $t) * 1000)];
    }
}
