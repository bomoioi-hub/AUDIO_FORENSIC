<?php

namespace App\Services;

use App\Exceptions\ActionError;
use App\Exceptions\AiServiceError;
use App\Jobs\AdvanceAnalysis;
use App\Models\AnalysisJob;
use App\Models\Evidence;
use App\Models\ForensicCase;
use App\Support\Labels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mesin status pemrosesan. Setiap tick() mengerjakan satu langkah pendek lalu kembali ke antrean, sehingga worker
 * tidak tertahan dan pekerjaan dapat dilanjutkan dari tahap yang gagal.
 */
class AnalysisPipeline
{
    /** Unit kerja => tahap yang dicakup, menurut jenis pekerjaan. */
    private const PLANS = [
        'pipeline' => ['done' => ['identitas', 'berkas'], 'prepare' => ['hash', 'ekstraksi'], 'speech' => ['preprocessing'], 'transcribe' => ['transkripsi'], 'diarize' => ['diarization'],
            'metadata' => ['metadata'], 'analyze' => ['waveform', 'spectrogram', 'noise', 'kontinuitas', 'indikasi'], 'finish' => ['penyimpanan']],
        'transcribe' => ['prepare' => ['hash', 'ekstraksi'], 'speech' => ['preprocessing'], 'transcribe' => ['transkripsi']],
        'diarize' => ['prepare' => ['hash', 'ekstraksi'], 'speech' => ['preprocessing'], 'diarize' => ['diarization']],
        'analyze' => ['prepare' => ['hash', 'ekstraksi'], 'metadata' => ['metadata'], 'analyze' => ['waveform', 'spectrogram', 'noise', 'kontinuitas', 'indikasi']],
        'spectrogram' => ['prepare' => ['hash', 'ekstraksi'], 'render' => ['spectrogram']],
        'enhance' => ['prepare' => ['hash', 'ekstraksi'], 'enhance' => ['peningkatan']],
        'segment' => ['prepare' => ['hash', 'ekstraksi'], 'segment' => ['potongan']],
    ];

    public const TYPES = ['pipeline' => 'Pemeriksaan lengkap', 'transcribe' => 'Transkripsi ulang', 'diarize' => 'Pemisahan pembicara ulang', 'analyze' => 'Analisis teknis ulang',
        'spectrogram' => 'Spektrogram rentang', 'enhance' => 'Peningkatan audio', 'segment' => 'Ekspor segmen'];

    /** Batas progres analisis teknis Python untuk setiap tahap. */
    private const ANALYZE_BOUNDS = ['waveform' => 0.55, 'spectrogram' => 0.72, 'noise' => 0.78, 'kontinuitas' => 0.88, 'indikasi' => 1.0];

    public function __construct(private AiClient $ai, private ResultStore $store, private EvidenceVault $vault, private Settings $settings, private Custody $custody, private Audit $audit, private Notifier $notify) {}

    public function start(Evidence $e, string $type = 'pipeline', array $options = []): AnalysisJob
    {
        if ($e->purged_at) {
            throw new ActionError('Isi barang bukti ini sudah dihapus.');
        }
        if ($e->jobs()->where('type', $type)->whereIn('status', ['queued', 'running'])->exists()) {
            throw new ActionError('Proses yang sama masih berjalan untuk barang bukti ini.');
        }
        $exam = $e->case->registration->examination_type;
        $stages = [];
        foreach (self::PLANS[$type] as $unit => $keys) {
            $skip = $type === 'pipeline' && (($exam === 'teknis' && in_array($unit, ['speech', 'transcribe', 'diarize'], true)) || ($exam === 'transkripsi' && $unit === 'analyze'));
            foreach ($keys as $k) {
                $stages[] = ['key' => $k, 'unit' => $unit, 'label' => Labels::STAGES[$k] ?? ['peningkatan' => 'Peningkatan audio', 'potongan' => 'Pemotongan segmen'][$k],
                    'status' => $unit === 'done' ? 'completed' : ($skip ? 'skipped' : 'pending'), 'progress' => null];
            }
        }
        $job = $e->jobs()->create(['type' => $type, 'status' => 'queued', 'stages' => $stages, 'options' => $options + $this->defaults(), 'requested_by' => auth()->id()]);
        if ($type === 'pipeline') {
            $this->moveCase($e->case, 'antrean', 'Barang bukti '.$e->evidence_number.' masuk antrean AI');
        }
        $this->audit->log('pemrosesan_ai_diminta', $e, after: ['jenis' => $type]);
        AdvanceAnalysis::dispatch($job->id)->afterCommit();

        return $job;
    }

    /** Lanjutkan pekerjaan yang gagal atau dibatalkan; tahap yang sudah selesai tidak diulang. */
    public function resume(AnalysisJob $job): void
    {
        if ($job->isActive()) {
            throw new ActionError('Proses ini masih berjalan.');
        }
        if ($job->evidence->purged_at) {
            throw new ActionError('Isi barang bukti ini sudah dihapus.');
        }
        foreach ($job->stages as $s) {
            if (in_array($s['status'], ['failed', 'running'], true) || ($s['status'] === 'completed' && $s['unit'] === 'prepare')) {
                $job->setStage($s['key'], 'pending');
            }
        }
        $job->fill(['status' => 'queued', 'attempts' => 0, 'remote_job_id' => null, 'error_code' => null, 'error_message' => null, 'finished_at' => null])->save();
        AdvanceAnalysis::dispatch($job->id)->afterCommit();
    }

    public function cancel(AnalysisJob $job): void
    {
        if (! $job->isActive()) {
            return;
        }
        if ($job->remote_job_id) {
            try {
                $this->ai->cancel($job->remote_job_id);
            } catch (AiServiceError) {
                // layanan mati berarti pekerjaannya memang sudah berhenti
            }
        }
        $job->update(['status' => 'cancelled', 'finished_at' => now(), 'remote_job_id' => null]);
        $this->audit->log('pemrosesan_ai_dibatalkan', $job->evidence, after: ['jenis' => $job->type]);
    }

    /** @return int|null jeda detik sampai tick berikutnya, atau null bila pekerjaan sudah berakhir */
    public function tick(AnalysisJob $job): ?int
    {
        if (! $job->isActive()) {
            return null;
        }
        if ($job->status === 'queued') {
            $job->update(['status' => 'running', 'started_at' => $job->started_at ?? now()]);
            if ($job->type === 'pipeline') {
                $this->moveCase($job->evidence->case, 'diproses_ai');
                $this->notify->team($job->evidence->case, 'Proses AI dimulai', $job->evidence->evidence_number);
                $this->notify->applicant($job->evidence->case, 'Proses AI dimulai', 'Audio Anda sedang diproses.');
            }
        }
        $stage = collect($job->stages)->first(fn ($s) => in_array($s['status'], ['pending', 'running'], true));
        if (! $stage) {
            $this->complete($job);

            return null;
        }
        $unit = $stage['unit'];
        try {
            return $job->remote_job_id ? $this->poll($job, $unit) : $this->begin($job, $unit);
        } catch (AiServiceError $e) {
            return $this->failure($job, $unit, $e);
        } catch (Throwable $e) {
            Log::error("Tahap $unit gagal", ['job' => $job->uuid, 'exception' => $e]);

            return $this->failure($job, $unit, new AiServiceError($e instanceof ActionError ? $e->getMessage() : 'Kesalahan internal pada tahap ini.', 'internal', false));
        }
    }

    /** Dipanggil bila worker sendiri berhenti di tengah jalan. */
    public function abort(AnalysisJob $job, string $message): void
    {
        if ($job->isActive()) {
            $this->finishFailed($job, 'worker', $message);
        }
    }

    private function begin(AnalysisJob $job, string $unit): int
    {
        $e = $job->evidence;
        $o = $job->options;
        $this->mark($job, $unit, 'running');
        $job->save();
        $src = $unit === 'prepare' ? null : basename($this->vault->workingCopy($e)->stored_path);
        $speech = in_array($unit, ['transcribe', 'diarize'], true) ? $this->speechFile($e) : null;
        $remote = null;
        switch ($unit) {
            case 'prepare':
                if (! $this->vault->verify($e, 'sebelum pemeriksaan')) {
                    throw new AiServiceError('Hash barang bukti tidak cocok dengan saat penerimaan. Pemrosesan dihentikan.', 'integrity', false);
                }
                $this->vault->workingCopy($e);
                $this->custody->record($e->case, $e, 'pemrosesan_ai', ['purpose' => self::TYPES[$job->type]]);
                break;
            case 'speech':
                if (! $this->speechFile($e, false)) {
                    $remote = $this->ai->submit('extract', $e->uuid, $src, ['task' => 'working']);
                }
                break;
            case 'transcribe':
                $remote = $this->ai->submit('transcribe', $e->uuid, $speech, ['model' => $o['model'], 'device' => $o['device'], 'mode' => $o['mode'], 'language' => $o['language'] === 'auto' ? null : $o['language']]);
                break;
            case 'diarize':
                $remote = $this->ai->submit('diarize', $e->uuid, $speech, ['num_speakers' => (int) $o['num_speakers'] ?: null, 'threshold' => (float) $o['threshold'], 'mode' => $o['mode']]);
                break;
            case 'metadata':
                $this->store->metadata($job, $this->ai->metadata($e->uuid, $src));
                break;
            case 'analyze':
                $remote = $this->ai->submit('analyze', $e->uuid, $src, ['options' => ['silence_threshold_db' => (float) $o['silence_threshold_db'], 'silence_min_duration' => (float) $o['silence_min_duration'], 'background_change_db' => (float) $o['background_change_db']]]);
                break;
            case 'render':
                $remote = $this->ai->submit('analyze', $e->uuid, $src, ['task' => 'spectrogram', 'options' => $o['region']]);
                break;
            case 'enhance':
                $remote = $this->ai->submit('enhance', $e->uuid, $src, ['filters' => $o['filters']]);
                break;
            case 'segment':
                $remote = $this->ai->submit('extract', $e->uuid, $src, ['task' => 'segment', 'start' => (float) $o['start'], 'end' => (float) $o['end']]);
                break;
            case 'finish':
                if (! $this->vault->verify($e, 'setelah pemeriksaan')) {
                    throw new AiServiceError('Hash barang bukti berubah setelah pemeriksaan. Periksa penyimpanan segera.', 'integrity', false);
                }
        }
        if (! $remote) {
            $this->mark($job, $unit, 'completed');
        }
        $job->fill(['remote_job_id' => $remote, 'current_stage' => $unit, 'attempts' => 0])->save();

        return $remote ? 2 : 0;
    }

    private function poll(AnalysisJob $job, string $unit): int
    {
        $r = $this->ai->job($job->remote_job_id);
        switch ($r['status']) {
            case 'completed':
                $this->store->save($job, $unit, $r['result']);
                $this->mark($job, $unit, 'completed');
                $job->fill(['remote_job_id' => null, 'attempts' => 0])->save();
                $job->logs()->create(['stage' => $unit, 'status' => 'completed', 'elapsed_seconds' => $r['elapsed']]);

                return 0;
            case 'failed':
                throw new AiServiceError($r['error']['message'] ?? 'Proses gagal.', $r['error']['code'] ?? 'failed', (bool) ($r['error']['retryable'] ?? false));
            case 'cancelled':
                $job->update(['status' => 'cancelled', 'finished_at' => now(), 'remote_job_id' => null]);

                return 0;
        }
        if ($unit === 'analyze') {
            $this->spreadAnalyze($job, (float) $r['progress']);
        } else {
            $this->mark($job, $unit, 'running', $r['progress']);
        }
        $job->attempts = 0;
        $job->save();

        return ($r['elapsed'] ?? 0) > 60 ? 5 : 2;
    }

    private function failure(AnalysisJob $job, string $unit, AiServiceError $e): ?int
    {
        $job->logs()->create(['stage' => $unit, 'status' => 'failed', 'message' => mb_strimwidth($e->getMessage(), 0, 490, '…')]);
        $job->remote_job_id = null;
        if ($e->retryable && $job->attempts < $this->settings->int('ai_max_retries')) {
            $job->attempts++;
            $job->fill(['error_code' => $e->errorCode, 'error_message' => $e->getMessage()])->save();

            return min(120, 5 * 2 ** ($job->attempts - 1));
        }
        $this->mark($job, $unit, 'failed');
        $job->fill(['error_code' => $e->errorCode, 'error_message' => $e->getMessage()])->save();
        // Tahap lain tidak bergantung pada transkripsi atau diarization, jadi tetap dilanjutkan.
        if (in_array($unit, ['transcribe', 'diarize', 'metadata', 'analyze'], true) && $job->type === 'pipeline' && $e->errorCode !== 'unavailable') {
            return 0;
        }
        $this->finishFailed($job, $e->errorCode, $e->getMessage());

        return null;
    }

    private function complete(AnalysisJob $job): void
    {
        if (collect($job->stages)->contains('status', 'failed')) {
            $this->finishFailed($job, $job->error_code ?? 'partial', $job->error_message ?? 'Sebagian tahap gagal.');

            return;
        }
        $job->update(['status' => 'completed', 'finished_at' => now(), 'progress' => 1, 'error_code' => null, 'error_message' => null, 'current_stage' => null]);
        $e = $job->evidence;
        $this->audit->log('pemrosesan_ai', $e, after: ['jenis' => $job->type]);
        if ($job->type === 'pipeline') {
            $this->settle($e->case);
            $this->notify->team($e->case, 'Proses AI selesai', $e->evidence_number.' siap diperiksa.', route('evidence.show', $e, false));
            $this->notify->applicant($e->case, 'Proses AI selesai', 'Audio Anda selesai diproses dan menunggu validasi pemeriksa.');
        }
    }

    private function finishFailed(AnalysisJob $job, string $code, string $message): void
    {
        $job->update(['status' => 'failed', 'finished_at' => now(), 'remote_job_id' => null, 'error_code' => $code, 'error_message' => mb_strimwidth($message, 0, 490, '…')]);
        $e = $job->evidence;
        $this->audit->log('pemrosesan_ai', $e, after: ['jenis' => $job->type, 'kesalahan' => $code], status: 'gagal');
        if ($job->type === 'pipeline') {
            $this->settle($e->case);
        }
        $this->notify->permission('jobs.monitor', 'Proses AI gagal', $e->evidence_number.': '.$message, route('jobs.index', [], false));
        $this->notify->team($e->case, 'Proses AI gagal', $e->evidence_number.': '.$message, route('evidence.show', $e, false));
    }

    /** Kasus baru diserahkan ke pemeriksa setelah seluruh barang buktinya selesai diproses. */
    private function settle(ForensicCase $case): void
    {
        if (! AnalysisJob::where('type', 'pipeline')->whereIn('status', ['queued', 'running'])->whereIn('evidence_id', $case->evidences()->select('id'))->exists()) {
            $this->moveCase($case, 'menunggu_pemeriksa', 'Pemrosesan AI berakhir');
        }
    }

    private function moveCase(ForensicCase $case, string $status, ?string $note = null): void
    {
        $case->refresh();
        if (in_array($case->status, ['terdaftar', 'menunggu_validasi', 'diterima', 'antrean', 'diproses_ai'], true)) {
            $case->moveTo($status, $note);
        }
    }

    private function mark(AnalysisJob $job, string $unit, string $status, ?float $progress = null): void
    {
        foreach ($job->stages as $s) {
            if ($s['unit'] === $unit && ! ($unit === 'analyze' && $status === 'running' && $s['key'] !== 'waveform')) {
                $job->setStage($s['key'], $status, $progress);
            }
        }
        $this->overall($job);
    }

    private function spreadAnalyze(AnalysisJob $job, float $p): void
    {
        $from = 0.0;
        foreach (self::ANALYZE_BOUNDS as $key => $to) {
            if ($p >= $to) {
                $job->setStage($key, 'completed');
            } elseif ($p >= $from) {
                $job->setStage($key, 'running', ($p - $from) / ($to - $from));
            }
            $from = $to;
        }
        $this->overall($job);
    }

    /** Porsi tahap yang selesai ditambah progres terukur tahap berjalan. Bukan perkiraan waktu. */
    private function overall(AnalysisJob $job): void
    {
        $s = collect($job->stages)->where('status', '!=', 'skipped');
        $job->progress = round($s->sum(fn ($x) => $x['status'] === 'completed' ? 1 : (float) ($x['progress'] ?? 0)) / max(1, $s->count()), 4);
    }

    private function speechFile(Evidence $e, bool $required = true): ?string
    {
        $d = $e->derivatives()->where('type', 'speech')->latest('id')->first();
        if ($d && is_file(\Storage::path($d->stored_path))) {
            return basename($d->stored_path);
        }
        if ($required) {
            throw new AiServiceError('Audio kerja 16 kHz belum tersedia.', 'missing_speech', false);
        }

        return null;
    }

    private function defaults(): array
    {
        $s = $this->settings;

        return ['model' => $s->get('ai_model'), 'device' => $s->get('ai_device'), 'mode' => $s->get('ai_mode'), 'language' => $s->get('ai_language'), 'num_speakers' => $s->int('ai_num_speakers'),
            'threshold' => $s->float('ai_diarization_threshold'), 'silence_threshold_db' => $s->float('silence_threshold_db'), 'silence_min_duration' => $s->float('silence_min_duration'), 'background_change_db' => $s->float('background_change_db')];
    }
}
