<?php

namespace Tests\Feature;

use App\Models\AnalysisJob;
use App\Models\Evidence;
use App\Models\Speaker;
use App\Services\AnalysisPipeline;
use App\Services\EvidenceVault;
use App\Services\Exporter;
use App\Services\Settings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Menjalankan layanan Python sesungguhnya. Aktif bila AFAI_TEST_PYTHON menunjuk ke python di virtual environment,
 * misalnya AFAI_TEST_PYTHON=python-service/.venv/bin/python php vendor/bin/phpunit --group integration
 */
#[Group('integration')]
class PythonIntegrationTest extends TestCase
{
    private ?Process $py = null;

    protected function setUp(): void
    {
        parent::setUp();
        $bin = getenv('AFAI_TEST_PYTHON');
        if (! $bin) {
            $this->markTestSkipped('AFAI_TEST_PYTHON belum diatur, jadi layanan Python tidak dijalankan.');
        }
        config(['afai.service_url' => 'http://127.0.0.1:8199']);
        Storage::makeDirectory('work');
        $this->py = new Process([realpath($bin) ? $bin : 'python', 'main.py'], base_path('python-service'), ['AFAI_PORT' => '8199', 'AFAI_INTERNAL_TOKEN' => config('afai.service_token'), 'AFAI_WORK_ROOT' => Storage::path('work')], timeout: null);
        $this->py->start();
        for ($i = 0; $i < 150; $i++) {
            if (rescue(fn () => Http::withOptions(['proxy' => ''])->withHeaders(['X-Internal-Token' => config('afai.service_token')])->timeout(2)->get('http://127.0.0.1:8199/health')->ok(), false, false)) {
                return;
            }
            usleep(200000);
        }
        $this->fail('Layanan Python tidak siap: '.$this->py->getErrorOutput());
    }

    protected function tearDown(): void
    {
        $this->py?->stop(5);
        parent::tearDown();
    }

    private function drive(AnalysisJob $job): AnalysisJob
    {
        $until = time() + 240;
        while (time() < $until && ($d = app(AnalysisPipeline::class)->tick($job->refresh())) !== null) {
            usleep($d ? 300000 : 0);
        }

        return $job->refresh();
    }

    /** Kasus wajib 12, beserta seluruh alat pemeriksa terhadap hasil yang benar-benar dihitung. */
    public function test_full_examination_leaves_the_original_untouched(): void
    {
        app(Settings::class)->put(['ai_model' => 'small', 'ai_language' => 'id']);
        [$reg] = $this->makeRegistration(file: 'rapat-disunting.wav');
        $e = $reg->case->evidences[0];
        $abs = Storage::path($e->file->stored_path);
        $before = [hash_file('sha512', $abs), filesize($abs), filemtime($abs)];
        $job = $this->drive(AnalysisJob::sole());
        $this->assertSame('completed', $job->status, (string) $job->error_message);
        clearstatcache();
        $this->assertSame($before, [hash_file('sha512', $abs), filesize($abs), filemtime($abs)]);
        $this->assertTrue(app(EvidenceVault::class)->verify($e, 'manual'));

        $e = Evidence::sole();
        foreach (['metadata', 'waveform', 'spectrogram', 'noise', 'clipping', 'silence', 'continuity', 'manipulation', 'diarization'] as $m) {
            $this->assertNotNull($e->result($m), $m);
        }
        $this->assertNotNull($e->transcription);
        $this->assertSame('id', $e->transcription->language);
        $this->assertGreaterThan(0, $e->findings()->whereNotNull('start_time')->count());
        $this->assertGreaterThanOrEqual(1, $e->speakers()->count());

        $this->actingAs($this->assign($e->case, $this->user('examiner')));
        $seg = $e->transcription->segments()->where('kind', '!=', 'no_speech')->first();
        $raw = $seg->raw_text ?? $seg->text;
        $this->putJson(route('exam.segment', [$e, $seg->id]), ['text' => 'Teks yang dikoreksi.', 'reason' => 'uji'])->assertOk()->assertJsonPath('is_edited', true);
        $this->getJson(route('exam.revisions', [$e, $seg->id]))->assertOk()->assertJsonFragment(['raw' => $raw]);
        $this->post(route('exam.transcript.validate', $e))->assertSessionHasNoErrors();
        $this->assertNotNull($e->transcription->fresh()->validated_at);

        foreach ([['type' => 'segment', 'start' => 1, 'end' => 2.5], ['type' => 'enhance', 'filters' => [['type' => 'high_pass', 'frequency' => 120]]], ['type' => 'spectrogram', 'start' => 1, 'end' => 3, 'fmin' => 0, 'fmax' => 4000, 'n_fft' => 1024]] as $o) {
            $this->post(route('exam.run', $e), $o)->assertSessionHasNoErrors();
            $j = $this->drive(AnalysisJob::latest('id')->first());
            $this->assertSame([$o['type'], 'completed'], [$j->type, $j->status], (string) $j->error_message);
        }
        $this->assertSame($before[0], hash_file('sha512', $abs));
        foreach ($e->derivatives as $d) {
            $this->assertSame($d->sha256, hash_file('sha256', Storage::path($d->stored_path)));
        }

        foreach (array_keys(Exporter::FORMATS) as $f) {
            $r = $this->get(route('evidence.export', [$e, $f]))->assertOk();
            $this->assertNotSame('', $r->baseResponse instanceof StreamedResponse ? $r->streamedContent() : ($r->getContent() ?: 'berkas'), $f);
        }
        foreach (['ringkasan', 'kronologi', 'topik', 'pembicara', 'teknis', 'draf'] as $t) {
            $this->postJson(route('exam.assistant', $e), ['task' => $t])->assertOk()->assertJsonStructure(['items']);
        }
        $this->assertNotNull(Speaker::first());
        $this->get(route('evidence.show', $e))->assertOk()->assertSee('Belum ada model yang dipasang dan divalidasi');
    }
}
