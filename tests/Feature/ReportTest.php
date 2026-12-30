<?php

namespace Tests\Feature;

use App\Exceptions\ActionError;
use App\Models\Report;
use App\Models\User;
use App\Services\ReportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportTest extends TestCase
{
    /** @return array{Report, User, User, User} */
    private function draft(): array
    {
        [$reg] = $this->makeRegistration();
        $reg->case->update(['status' => 'pemeriksaan']);
        $x = $this->assign($reg->case, $this->user('examiner'));
        $v = $this->assign($reg->case, $this->user('reviewer'), 'reviewer');
        $this->actingAs($x)->post(route('reports.store', $reg->case))->assertRedirect();

        return [Report::sole(), $x, $v, $this->user('leader')];
    }

    private function fill(Report $r): void
    {
        $t = 'Uraian pengujian yang cukup panjang untuk bagian ini.';
        $this->put(route('reports.update', $r), ['content' => ['interpretasi' => $t, 'kesimpulan_fakta' => $t, 'kesimpulan_pemeriksa' => $t], 'signature_method' => 'manual', 'confirm' => 1])->assertSessionHasNoErrors();
    }

    /** Kasus wajib 14: setiap jalan pintas menuju status terbit ditolak. */
    public function test_report_cannot_be_published_without_approval(): void
    {
        [$r, $x, $v, $l] = $this->draft();
        $this->post(route('reports.submit', $r)); // bagian wajib masih kosong
        $this->assertSame('draf', $r->refresh()->status);
        $this->fill($r);
        $publish = fn (User $u) => $this->actingAs($u)->post(route('reports.publish', $r), ['decision' => 'setuju'])->assertForbidden();
        $publish($l);
        $this->actingAs($x)->post(route('reports.submit', $r))->assertRedirect();
        $this->assertSame('menunggu_review', $r->refresh()->status);
        $this->assertNotNull($r->case->fresh()->examined_at);
        $publish($l);
        $publish($x);
        $publish($v);
        $this->post(route('reports.review', $r), ['decision' => 'setuju'])->assertRedirect(); // reviewer
        $this->assertSame('disetujui', $r->refresh()->status);
        $publish($x);
        $publish($v);
        $this->assertNull($r->refresh()->published_at);
        $this->assertDatabaseCount('report_versions', 0);
        try { // bahkan bila status diubah langsung tanpa catatan persetujuan
            $r->approvals()->delete();
            app(ReportService::class)->publish($r, $l);
            $this->fail('Penerbitan tanpa review seharusnya ditolak.');
        } catch (ActionError $e) {
            $this->assertStringContainsString('belum disetujui reviewer', $e->getMessage());
        }
    }

    public function test_author_cannot_review_or_publish_own_report(): void
    {
        [$r, $x] = $this->draft();
        $this->fill($r);
        $s = app(ReportService::class);
        $s->submit($r->refresh(), $x);
        foreach (['review' => fn () => $s->review($r, $x, true, null)] as $f) {
            try {
                $f();
                $this->fail();
            } catch (ActionError) {
                $this->assertSame('menunggu_review', $r->refresh()->status);
            }
        }
        $s->review($r, $this->user('super_admin'), true, null);
        $this->expectException(ActionError::class);
        $s->publish($r, $x);
    }

    public function test_full_workflow_pdf_verification_and_revocation(): void
    {
        [$r, $x, $v, $l] = $this->draft();
        $this->fill($r);
        $this->post(route('reports.submit', $r));
        $this->actingAs($v)->post(route('reports.review', $r), ['decision' => 'revisi'])->assertSessionHasErrors('note');
        $this->post(route('reports.review', $r), ['decision' => 'revisi', 'note' => 'Perjelas kesimpulan']);
        $this->assertSame(['revisi', 2], [$r->refresh()->status, $r->version]);
        $this->actingAs($x);
        $this->fill($r);
        $this->post(route('reports.submit', $r));
        $this->actingAs($v)->post(route('reports.review', $r), ['decision' => 'setuju']);
        $this->actingAs($l)->post(route('reports.publish', $r), ['decision' => 'setuju'])->assertSessionHasNoErrors();
        $r->refresh();
        $this->assertSame('terbit', $r->status);
        $ver = $r->versions()->sole();
        $pdf = Storage::get($ver->stored_path);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertSame($ver->sha256, hash('sha256', $pdf));
        $this->get(route('reports.download', $r))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('reports.docx', $r))->assertOk();

        $url = route('verify.report', $r->verification);
        $upload = fn ($bytes) => $this->post(route('verify.hash', $r->verification), ['file' => UploadedFile::fake()->createWithContent('l.pdf', $bytes)])->assertSessionHasNoErrors();
        $upload($pdf)->assertSessionHas('success');
        $upload($pdf.' ')->assertSessionHas('error');

        $this->post('/logout');
        $page = $this->get($url)->assertOk()->assertSee($r->report_number)->getContent();
        foreach (['Siti Contoh', 'wawancara.mp3', 'Uraian pengujian'] as $private) {
            $this->assertStringNotContainsString($private, $page);
        }
        $this->get(route('reports.download', $r))->assertNotFound();
        $this->get('/verifikasi/laporan/'.fake()->uuid())->assertNotFound();

        $this->actingAs($this->user('super_admin'))->post(route('reports.revoke', $r), ['reason' => 'Kesalahan penulisan nomor'])->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('Dicabut');
        $this->assertNull($r->case->fresh()->results_released_at);
        Storage::assertExists($ver->stored_path);
    }

    public function test_changed_evidence_blocks_publication(): void
    {
        [$r, $x, $v, $l] = $this->draft();
        $this->fill($r);
        $s = app(ReportService::class);
        $s->submit($r->refresh(), $x);
        $s->review($r, $v, true, null);
        $p = Storage::path($r->case->evidences[0]->file->stored_path);
        chmod($p, 0640);
        file_put_contents($p, 'x', FILE_APPEND);
        try {
            $s->publish($r, $l);
            $this->fail();
        } catch (ActionError $e) {
            $this->assertStringContainsString('tidak cocok', $e->getMessage());
        }
        $this->assertSame('disetujui', $r->refresh()->status);
    }
}
