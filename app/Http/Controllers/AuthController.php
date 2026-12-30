<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Services\Settings;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use PragmaRX\Google2FA\Google2FA;

class AuthController extends Controller
{
    public function __construct(private Audit $audit, private Settings $settings) {}

    public function form()
    {
        return view('auth.login');
    }

    public function login(Request $r)
    {
        $d = $r->validate(['email' => 'required|email|max:150', 'password' => 'required|string|max:200']);
        $keys = ['login:'.sha1(Str::lower($d['email'])) => $this->settings->int('login_max_attempts'), 'login-ip:'.sha1((string) $r->ip()) => $this->settings->int('login_max_attempts') * 5];
        foreach ($keys as $k => $max) {
            if (RateLimiter::tooManyAttempts($k, $max)) {
                return back()->withInput($r->only('email'))->withErrors(['email' => 'Terlalu banyak percobaan. Coba lagi dalam '.max(1, (int) ceil(RateLimiter::availableIn($k) / 60)).' menit.']);
            }
        }
        $u = User::where('email', $d['email'])->first();
        static $dummy;
        $ok = Hash::check($d['password'], $u?->password ?? ($dummy ??= Hash::make(Str::random(20))));
        if (! $ok || ! $u || ! $u->is_active) {
            foreach (array_keys($keys) as $k) {
                RateLimiter::hit($k, $this->settings->int('lockout_minutes') * 60);
            }
            $this->audit->log('login', $u, status: 'gagal', actor: Str::limit($d['email'], 140));

            return back()->withInput($r->only('email'))->withErrors(['email' => 'Email atau kata sandi tidak cocok, atau akun tidak aktif.']);
        }
        RateLimiter::clear(array_key_first($keys));
        if ($u->two_factor_confirmed_at) {
            $r->session()->put('2fa', ['id' => $u->id, 'until' => now()->addMinutes(5)->timestamp]);

            return redirect()->route('2fa');
        }

        return $this->complete($r, $u);
    }

    public function challenge(Request $r)
    {
        return $this->pending($r) ? view('auth.two-factor') : redirect()->route('login');
    }

    public function verify(Request $r)
    {
        $u = $this->pending($r);
        if (! $u) {
            return redirect()->route('login')->withErrors(['email' => 'Waktu verifikasi habis. Silakan masuk kembali.']);
        }
        $r->validate(['otp' => 'required|digits:6']);
        if (! self::checkOtp($u, $r->input('otp'))) {
            $this->audit->log('login_dua_langkah', $u, status: 'gagal', actor: $u->name);

            return back()->withErrors(['otp' => 'Kode tidak cocok atau sudah dipakai.']);
        }

        return $this->complete($r, $u);
    }

    /** Setiap kode hanya berlaku satu kali. */
    public static function checkOtp(User $u, string $otp): bool
    {
        $step = (new Google2FA)->verifyKeyNewer((string) $u->two_factor_secret, $otp, (int) Cache::get("otp:{$u->id}", 0));
        if ($step === false) {
            return false;
        }
        Cache::put("otp:{$u->id}", is_int($step) ? $step : (new Google2FA)->getTimestamp(), 300);

        return true;
    }

    public function logout(Request $r)
    {
        $this->audit->log('logout', $r->user());
        Auth::guard('web')->logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect()->route('landing');
    }

    public function forgot()
    {
        return view('auth.forgot');
    }

    public function sendReset(Request $r)
    {
        $r->validate(['email' => 'required|email|max:150']);
        rescue(fn () => Password::sendResetLink($r->only('email') + ['is_active' => true]));
        $this->audit->log('permintaan_reset_kata_sandi', actor: Str::limit($r->input('email'), 140));

        return back()->with('success', 'Bila email terdaftar dan layanan email aktif, tautan pengaturan ulang telah dikirim. Jika tidak menerimanya, hubungi Super Admin.');
    }

    public function reset(Request $r, string $token)
    {
        return view('auth.reset', ['token' => $token, 'email' => $r->query('email')]);
    }

    public function updatePassword(Request $r)
    {
        $d = $r->validate(['token' => 'required|string', 'email' => 'required|email', 'password' => ['required', 'confirmed', PasswordRule::defaults()]]);
        $status = Password::reset($d, function (User $u, string $p) {
            $u->forceFill(['password' => $p, 'remember_token' => Str::random(60)])->save();
            $u->tokens()->delete();
            event(new PasswordReset($u));
            $this->audit->log('reset_kata_sandi', $u, actor: $u->name);
        });

        return $status === Password::PASSWORD_RESET ? redirect()->route('login')->with('success', 'Kata sandi berhasil diganti. Silakan masuk.') : back()->withErrors(['email' => 'Tautan tidak berlaku atau sudah kedaluwarsa.']);
    }

    private function pending(Request $r): ?User
    {
        $p = $r->session()->get('2fa');

        return $p && $p['until'] >= now()->timestamp ? User::where('is_active', true)->find($p['id']) : null;
    }

    private function complete(Request $r, User $u)
    {
        $r->session()->forget('2fa');
        Auth::login($u);
        $r->session()->regenerate();
        $u->forceFill(['last_login_at' => now(), 'last_login_ip' => $this->settings->bool('log_ip') ? $r->ip() : null])->save();
        $this->audit->log('login', $u);

        return redirect()->intended(route('home.user'));
    }
}
