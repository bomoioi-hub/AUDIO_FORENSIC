<?php

namespace App\Services;

use App\Models\ForensicCase;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/** Akses pemohon tanpa akun: nomor registrasi ditambah kode akses, berlaku selama sesi browser. */
class ApplicantAccess
{
    private const KEY = 'applicant_registrations';

    public function __construct(private Settings $settings, private Audit $audit) {}

    /** @return array{?Registration, ?string} registrasi bila berhasil, atau pesan gagal yang tidak membedakan sebabnya */
    public function attempt(string $number, string $code, string $ip): array
    {
        $max = $this->settings->int('access_max_attempts');
        $lock = $this->settings->int('lockout_minutes');
        $key = 'akses:'.sha1($ip);
        if (RateLimiter::tooManyAttempts($key, $max * 3)) {
            return [null, 'Terlalu banyak percobaan. Coba lagi dalam '.max(1, (int) ceil(RateLimiter::availableIn($key) / 60)).' menit.'];
        }
        $reg = Registration::where('registration_number', strtoupper(trim($number)))->with('accessToken')->first();
        $token = $reg?->accessToken;
        $locked = $token?->locked_until?->isFuture() ?? false;
        // Hash selalu diperiksa agar waktu respons tidak membocorkan keberadaan nomor registrasi.
        $ok = Hash::check(RegistrationService::normalize($code), $token?->code_hash ?? $this->dummy()) && $token && ! $locked;
        if ($ok) {
            RateLimiter::clear($key);
            $token->update(['failed_attempts' => 0, 'locked_until' => null, 'last_used_at' => now()]);
            session()->regenerate();
            $this->grant($reg);
            $this->audit->log('akses_pemohon', $reg, actor: 'Pemohon '.$reg->registration_number);

            return [$reg, null];
        }
        RateLimiter::hit($key, $lock * 60);
        if ($token && ! $locked) {
            $n = $token->failed_attempts + 1;
            $token->update($n >= $max ? ['failed_attempts' => 0, 'locked_until' => now()->addMinutes($lock)] : ['failed_attempts' => $n]);
        }
        $this->audit->log('akses_pemohon', $reg, status: 'gagal');

        return [null, 'Nomor registrasi atau kode akses tidak cocok, atau akses sedang dikunci sementara. Setelah '.$max.' kali gagal, akses dikunci '.$lock.' menit.'];
    }

    public function grant(Registration $reg): void
    {
        session()->put(self::KEY, collect(session(self::KEY, []))->push($reg->id)->unique()->values()->all());
    }

    public function revoke(): void
    {
        session()->forget(self::KEY);
    }

    public function ids(?User $user = null): array
    {
        $ids = session()->isStarted() || app()->runningUnitTests() ? session(self::KEY, []) : [];
        if ($user?->hasPermission('applicant.access') && ! $user->hasRole('super_admin')) {
            $ids = [...$ids, ...Registration::whereHas('applicant', fn ($q) => $q->where('user_id', $user->id))->pluck('id')->all()];
        }

        return array_values(array_unique($ids));
    }

    public function owns(?User $user, ForensicCase $case): bool
    {
        return in_array($case->registration_id, $this->ids($user), true);
    }

    private function dummy(): string
    {
        static $h;

        return $h ??= Hash::make('tidak-ada-registrasi');
    }
}
