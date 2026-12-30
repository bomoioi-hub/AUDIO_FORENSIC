<?php

namespace Tests\Feature;

use App\Exceptions\ActionError;
use App\Exceptions\AiServiceError;
use App\Jobs\AdvanceAnalysis;
use App\Models\AnalysisJob;
use App\Models\AuditLog;
use App\Models\CustodyLog;
use App\Models\Evidence;
use App\Services\AiClient;
use App\Services\AnalysisPipeline;
use App\Services\Audit;
use App\Services\EvidenceVault;
use App\Services\Settings;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

class EvidenceTest extends TestCase
{
    private function evidence(): Evidence
    {
        return $this->makeRegistration()[0]->case->evidences[0];
    }

    private function drive(AnalysisJob $job): AnalysisJob
    {
        for ($i = 0; $i < 60 && app(AnalysisPipeline::class)->tick($job->refresh()) !== null; $i++);

        return $job->refresh();
    }

    /** Kasus wajib 13. */
    public function test_hash_verification_detects_any_change(): void
    {
        $e = $this->evidence();
        $v = app(EvidenceVault::class);
        $this->assertTrue($v->verify($e, 'manual'));
        $abs = Storage::path($e->file->stored_path);
        $this->assertSame('0440', substr(sprintf('%o', fileperms($abs)), -4));
        chmod($abs, 0640);
        $b = file_get_contents($abs);
        $b[1000] = chr(ord($b[1000]) ^ 1); // satu bit
        file_put_contents($abs, $b);
        $this->assertFalse($v->verify($e->fresh(), 'manual'));
        $this->assertSame('mismatch', $e->fresh()->integrity_status);
        $job = $this->drive(AnalysisJob::sole());
        $this->assertSame(['failed', 'integrity'], [$job->status, $job->error_code]);
    }

    /** Kasus wajib 16: layanan AI mati, aplikasi tetap melayani. */
    public function test_application_keeps_working_when_ai_service_is_down(): void
    {
        Http::fake(fn () => throw new ConnectionException('mati'));
        $this->post('/registrasi', $this->form())->assertRedirect();
        $job = $this->drive(AnalysisJob::sole());
        $this->assertSame(['failed', 'unavailable'], [$job->status, $job->error_code]);
        $this->assertGreaterThan(1, $job->logs()->count());
        $this->get('/')->assertOk();
        $this->get('/registrasi')->assertOk();
        $this->actingAs($this->user('super_admin'));
        foreach (['/dasbor', '/proses-ai', '/pengaturan/sistem', route('evidence.show', $job->evidence)] as $u) {
            $this->get($u)->assertOk();
        }
    }

    /** Kasus wajib 17: dapat dilanjutkan, dapat dibatalkan, tidak dapat dobel. */
    public function test_failed_job_can_be_resumed_and_cancelled(): void
    {
        $e = $this->evidence();
        $admin = $this->user('super_admin');
        $down = true;
        Http::fake(function ($r) use (&$down) {
            if ($down) {
                throw new ConnectionException('mati');
            }

            return Http::response(['error' => ['code' => 'bad_audio', 'message' => 'Tidak dapat dibaca']], 422);
        });
        $job = $this->drive(AnalysisJob::sole());
        $this->assertSame('failed', $job->status);
        $this->actingAs($admin)->post(route('jobs.resume', $job))->assertRedirect();
        $this->assertSame('queued', $job->refresh()->status);
        $this->post(route('exam.run', $e), ['type' => 'pipeline']);
        $this->assertSame(1, $e->jobs()->where('type', 'pipeline')->count());
        $this->post(route('jobs.cancel', $job))->assertRedirect();
        $this->assertSame('cancelled', $job->refresh()->status);
        $down = false;
        app(AnalysisPipeline::class)->resume($job);
        $job = $this->drive($job);
        $this->assertSame('failed', $job->status);
        $this->assertStringContainsString('Tidak dapat dibaca', $job->error_message);
    }

    public function test_worker_crash_marks_job_failed(): void
    {
        $this->evidence();
        $job = AnalysisJob::sole();
        (new AdvanceAnalysis($job->id))->failed(new \RuntimeException('worker berhenti'));
        $this->assertSame('failed', $job->refresh()->status);
    }

    public function test_logs_are_append_only_and_tampering_is_detected(): void
    {
        $this->evidence();
        app(Audit::class)->log('uji', null, after: ['z' => 1, 'a' => ['k' => true, 'b' => null]]);
        $this->assertTrue(CustodyLog::verifyChain()['valid']);
        $this->assertTrue(AuditLog::verifyChain()['valid']);
        $row = CustodyLog::first();
        foreach ([fn () => $row->update(['purpose' => 'x']), fn () => $row->delete()] as $f) {
            try {
                $f();
                $this->fail('Catatan seharusnya tidak dapat diubah.');
            } catch (LogicException) {
            }
        }
        DB::table('evidence_custody_logs')->where('id', $row->id)->update(['purpose' => 'diubah langsung']);
        $this->assertSame(['valid' => false, 'checked' => 0, 'broken_id' => $row->id], CustodyLog::verifyChain());
        DB::table('audit_logs')->orderBy('id')->limit(1)->delete();
        $this->assertFalse(AuditLog::verifyChain()['valid']);
    }

    public function test_purge_needs_expired_retention_no_hold_and_closed_case(): void
    {
        $e = $this->evidence();
        $v = app(EvidenceVault::class);
        $refuse = function () use ($v, $e) {
            try {
                $v->purge($e->fresh(), 'uji penghapusan');
                $this->fail('Penghapusan seharusnya ditolak.');
            } catch (ActionError) {
                Storage::assertExists($e->file->stored_path);
            }
        };
        $refuse(); // masih dalam pemeriksaan
        $e->case->update(['status' => 'selesai']);
        $refuse(); // selesai, tetapi belum diarsipkan
        $e->case->update(['status' => 'diarsipkan']);
        $refuse(); // masa retensi belum habis
        $e->update(['retention_until' => now()->subDay(), 'legal_hold' => true]);
        $refuse(); // penahanan hukum
        $e->update(['legal_hold' => false]);
        $e->jobs()->update(['status' => 'cancelled']);
        $v->purge($e->fresh(), 'uji penghapusan');
        Storage::assertMissing($e->file->stored_path);
        $this->assertNotNull($e->file->fresh()->sha256);
        $this->assertDatabaseHas('evidence_custody_logs', ['evidence_id' => $e->id, 'activity' => 'penghapusan']);
        $this->assertTrue(CustodyLog::verifyChain()['valid']);
    }

    public function test_database_refuses_to_cascade_delete_evidence(): void
    {
        $e = $this->evidence();
        foreach (['cases' => $e->case_id, 'user_registrations' => $e->case->registration_id, 'evidences' => $e->id] as $t => $id) {
            try {
                DB::table($t)->where('id', $id)->delete();
                $this->fail("$t terhapus.");
            } catch (QueryException) {
                $this->assertDatabaseHas($t, ['id' => $id]);
            }
        }
    }

    public function test_client_cannot_supply_a_path_or_unknown_filter(): void
    {
        $e = $this->evidence();
        $this->actingAs($this->assign($e->case, $this->user('examiner')));
        $this->post(route('exam.run', $e), ['type' => 'enhance', 'filters' => [['type' => 'high_pass; rm -rf /', 'cutoff' => 100]]])->assertSessionHasErrors();
        $this->post(route('exam.run', $e), ['type' => 'segment', 'start' => 5, 'end' => 2])->assertSessionHasErrors();
        $this->expectException(ActionError::class);
        app(EvidenceVault::class)->derive($e, 'enhanced', 'x', "work/{$e->uuid}/../../../.env");
    }

    public function test_ai_client_refuses_non_local_service(): void
    {
        Http::fake();
        config(['afai.service_url' => 'http://contoh.org:8100']);
        try {
            app(AiClient::class)->health();
            $this->fail('Alamat luar seharusnya ditolak.');
        } catch (AiServiceError $x) {
            $this->assertSame('invalid_url', $x->errorCode);
        }
        Http::assertNothingSent();
    }

    public function test_settings_defaults_match_schema(): void
    {
        foreach (config('afai.settings') as $k => $f) {
            $this->assertFalse(validator([$k => $f[3]], [$k => $f[4]])->fails(), $k);
        }
        $this->assertSame('id', app(Settings::class)->get('ai_language'));
    }
}
