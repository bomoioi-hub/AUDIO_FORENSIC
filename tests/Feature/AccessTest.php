<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\RegistrationService;
use App\Services\Settings;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AccessTest extends TestCase
{
    /** Kasus wajib 10. */
    public function test_applicant_cannot_see_another_applicants_case(): void
    {
        [$a, $b] = [$this->user('applicant'), $this->user('applicant')];
        [$regA] = $this->makeRegistration(account: $a);
        [$regB] = $this->makeRegistration(account: $b);
        $regA->case->update(['results_released_at' => now()]);
        $regB->case->update(['results_released_at' => now()]);
        $mine = $regA->case->evidences[0];
        $other = $regB->case->evidences[0];
        $this->actingAs($a);
        $this->get(route('evidence.show', $mine))->assertOk();
        $this->get(route('status.show', $regA))->assertOk();
        foreach ([route('evidence.show', $other), route('evidence.stream', $other), route('evidence.export', [$other, 'transkripsi-txt'])] as $u) {
            $this->assertContains($this->get($u)->status(), [403, 404], $u);
        }
        $this->get(route('status.show', $regB))->assertDontSee($regB->registration_number);
        $this->get(route('register.receipt', $regB))->assertNotFound();
        $this->get('/riwayat')->assertOk()->assertSee($regA->registration_number)->assertDontSee($regB->registration_number);
        foreach (['/dasbor', '/kasus', '/barang-bukti', '/audit', '/pengguna', '/cadangan', route('cases.show', $regA->case)] as $u) {
            $this->get($u)->assertForbidden();
        }
    }

    /** Kasus wajib 11. */
    public function test_results_need_a_valid_access_code_and_release(): void
    {
        [$reg, $code] = $this->makeRegistration();
        $e = $reg->case->evidences[0];
        $deny = fn () => $this->assertContains($this->get(route('evidence.show', $e))->status(), [302, 403, 404]);
        $deny();
        $this->post('/status', ['registration_number' => $reg->registration_number, 'access_code' => 'AAAA-BBBB-CCCC-DDDD'])->assertSessionHasErrors();
        $this->get(route('status.show', $reg))->assertDontSee($reg->case->case_number);
        $this->post('/status', ['registration_number' => $reg->registration_number, 'access_code' => strtolower(str_replace('-', ' ', $code))])->assertRedirect(route('status.show', $reg));
        $this->get(route('status.show', $reg))->assertOk()->assertSee($reg->case->case_number);
        $deny(); // kode benar, tetapi hasil belum dibuka
        $reg->case->update(['results_released_at' => now()]);
        $this->get(route('evidence.show', $e))->assertOk();
        $this->post('/status/keluar');
        $deny();
    }

    public function test_access_code_locks_after_repeated_failures_and_can_be_reissued(): void
    {
        [$reg, $code] = $this->makeRegistration();
        $try = fn ($c) => $this->post('/status', ['registration_number' => $reg->registration_number, 'access_code' => $c]);
        for ($i = 0; $i < app(Settings::class)->int('access_max_attempts'); $i++) {
            $try('AAAA-BBBB-CCCC-DDDD')->assertSessionHasErrors();
        }
        $try($code)->assertSessionHasErrors(); // terkunci walaupun kodenya benar
        $new = app(RegistrationService::class)->reissue($reg);
        RateLimiter::clear('akses:'.sha1('127.0.0.1'));
        $try($code)->assertSessionHasErrors();
        $try($new)->assertRedirect(route('status.show', $reg));
    }

    /** Kasus wajib 15. */
    public function test_private_files_are_not_reachable_by_public_url(): void
    {
        [$reg] = $this->makeRegistration();
        $e = $reg->case->evidences[0];
        $p = $e->file->stored_path;
        $this->assertStringNotContainsString('wawancara', $p);
        foreach (["/storage/$p", "/$p", "/storage/app/private/$p", '/storage/../app/private/'.$p, '/.env', '/storage/logs/laravel.log'] as $u) {
            $this->assertContains($this->get($u)->status(), [403, 404], $u);
        }
        $this->assertArrayNotHasKey('url', config('filesystems.disks.local'));
        $this->assertFalse((bool) (config('filesystems.disks.local.serve') ?? false));
        $this->assertStringStartsNotWith(realpath(public_path()), Storage::path($p));
        foreach (['evidence.stream', 'evidence.original'] as $n) {
            $this->assertContains($this->get(route($n, $e))->status(), [302, 403, 404]);
        }
    }

    public function test_examiner_only_sees_assigned_cases(): void
    {
        [$reg] = $this->makeRegistration();
        $e = $reg->case->evidences[0];
        $x = $this->user('examiner');
        $this->actingAs($x)->get(route('cases.show', $reg->case))->assertForbidden();
        $this->get(route('evidence.show', $e))->assertForbidden();
        $this->assign($reg->case, $x);
        $this->get(route('cases.show', $reg->case))->assertOk();
        $this->get(route('evidence.show', $e))->assertOk();
        foreach (['/pengguna', '/pengaturan', '/cadangan', '/audit', '/role'] as $u) {
            $this->get($u)->assertForbidden();
        }
    }

    public function test_login_lockout_logout_and_inactive_account(): void
    {
        $u = $this->user('admin');
        $this->post('/login', ['email' => $u->email, 'password' => 'Sandi-Uji-2026'])->assertRedirect();
        $this->assertAuthenticatedAs($u);
        $this->post('/logout');
        $this->assertGuest();
        for ($i = 0; $i < app(Settings::class)->int('login_max_attempts'); $i++) {
            $this->post('/login', ['email' => $u->email, 'password' => 'salah'])->assertSessionHasErrors('email');
        }
        $this->post('/login', ['email' => $u->email, 'password' => 'Sandi-Uji-2026'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertStringNotContainsString('Sandi-Uji-2026', json_encode(AuditLog::all()));
        $off = User::factory()->role('admin')->create(['is_active' => false]);
        $this->post('/login', ['email' => $off->email, 'password' => 'Sandi-Uji-2026'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_two_factor_login(): void
    {
        $g = new Google2FA;
        $secret = $g->generateSecretKey();
        $u = $this->user('super_admin');
        $u->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();
        $this->assertStringNotContainsString($secret, $u->getRawOriginal('two_factor_secret'));
        $this->post('/login', ['email' => $u->email, 'password' => 'Sandi-Uji-2026'])->assertRedirect(route('2fa'));
        $this->assertGuest();
        $this->post('/login/verifikasi', ['otp' => '000000'])->assertSessionHasErrors();
        $this->assertGuest();
        $this->post('/login/verifikasi', ['otp' => $g->getCurrentOtp($secret)]);
        $this->assertAuthenticatedAs($u);
    }

    public function test_every_staff_page_opens_for_super_admin(): void
    {
        [$reg] = $this->makeRegistration();
        $this->actingAs($this->user('super_admin'));
        foreach (['/dasbor', '/data-registrasi', '/institusi', '/kasus', '/barang-bukti', '/proses-ai', '/laporan', '/evaluasi', '/permintaan-privasi', '/pengguna', '/pengguna/baru', '/role', '/template-laporan', '/audit',
            '/pengaturan', '/pengaturan/ai', '/pengaturan/instansi', '/pengaturan/model', '/pengaturan/sistem', '/cadangan', '/notifikasi', '/akun', route('cases.show', $reg->case), route('evidence.show', $reg->case->evidences[0]), route('registrations.show', $reg)] as $u) {
            $this->get($u)->assertOk();
        }
    }

    public function test_security_headers_and_locked_installer(): void
    {
        $r = $this->get('/')->assertOk();
        $this->assertStringContainsString("script-src 'self'", $r->headers->get('Content-Security-Policy'));
        $r->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options');
        $this->get('/install')->assertNotFound();
        $this->post('/install/9', ['email' => 'x@x.test'])->assertNotFound();
        config(['afai.installed_file' => '/tidak/ada']);
        $this->get('/')->assertRedirect('/install');
        $this->get('/install')->assertOk();
        $this->post('/install/9', ['email' => 'x@x.test'])->assertForbidden(); // langkah tidak dapat dilompati
    }

    public function test_api_requires_token_and_respects_assignment(): void
    {
        [$reg] = $this->makeRegistration();
        $this->getJson('/api/v1/cases')->assertUnauthorized();
        $x = $this->user('examiner');
        $h = ['Authorization' => 'Bearer '.$x->createToken('uji')->plainTextToken];
        $this->getJson('/api/v1/me', $h)->assertOk();
        $this->assertStringNotContainsString($reg->case->case_number, $this->getJson('/api/v1/cases', $h)->assertOk()->getContent());
        $this->getJson('/api/v1/cases/'.$reg->case->uuid, $h)->assertForbidden();
        $e = $reg->case->evidences[0];
        $this->getJson('/api/v1/evidences/'.$e->uuid, $h)->assertForbidden();
        $this->assign($reg->case, $x);
        $this->getJson('/api/v1/cases/'.$reg->case->uuid, $h)->assertOk();
        $this->postJson("/api/v1/evidences/{$e->uuid}/verify-hash", [], $h)->assertOk();
        $this->getJson("/api/v1/evidences/{$e->uuid}/custody", $h)->assertOk();
    }
}
