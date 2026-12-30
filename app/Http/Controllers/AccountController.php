<?php

namespace App\Http\Controllers;

use App\Models\Registration;
use App\Services\ApplicantAccess;
use App\Services\Audit;
use App\Services\Qr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;
use PragmaRX\Google2FA\Google2FA;

class AccountController extends Controller
{
    public function __construct(private Audit $audit, private ApplicantAccess $access) {}

    public function home(Request $r)
    {
        return redirect()->route(match (true) {
            $r->user()->can('dashboard.view') => 'dashboard', $r->user()->isStaff() => 'cases.index', default => 'history',
        });
    }

    public function history(Request $r)
    {
        return view('account.history', ['rows' => Registration::whereIn('id', $this->access->ids($r->user()))->with('case.evidences.file', 'applicant')->latest('id')->paginate(15)]);
    }

    /** Pemohon yang sudah membuka registrasinya dengan kode akses dapat menyimpannya ke akun. */
    public function link(Request $r, Registration $registration)
    {
        abort_unless($this->access->owns($r->user(), $registration->case) && ! $registration->applicant->user_id, 403);
        $registration->applicant->update(['user_id' => $r->user()->id]);
        $this->audit->log('penautan_registrasi', $registration);

        return redirect()->route('history')->with('success', 'Registrasi disimpan ke akun Anda.');
    }

    public function show(Request $r)
    {
        $u = $r->user();
        $setup = $u->two_factor_secret && ! $u->two_factor_confirmed_at ? $u->two_factor_secret : null;

        return view('account.show', ['u' => $u, 'setup' => $setup, 'qr' => $setup ? Qr::dataUri((new Google2FA)->getQRCodeUrl(config('app.name'), $u->email, $setup)) : null, 'tokens' => $u->tokens()->latest('id')->get()]);
    }

    public function update(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|min:3|max:150', 'position' => 'nullable|string|max:150', 'signature' => 'nullable|image|mimes:png,jpg,jpeg|max:1024|dimensions:max_width=3000,max_height=2000']);
        $u = $r->user();
        $before = $u->only('name', 'position');
        $u->fill(['name' => $d['name'], 'position' => $d['position'] ?? null]);
        if ($r->hasFile('signature')) {
            $u->signature_path = $r->file('signature')->store('signatures');
        }
        $u->save();
        $this->audit->log('perubahan_profil', $u, $before, $u->only('name', 'position'));

        return back()->with('success', 'Profil disimpan.');
    }

    public function signature(Request $r)
    {
        $p = $r->user()->signature_path;
        abort_unless($p && Storage::exists($p), 404);

        return response()->file(Storage::path($p), ['Cache-Control' => 'private, no-store']);
    }

    public function password(Request $r)
    {
        $d = $r->validate(['current_password' => 'required|current_password', 'password' => ['required', 'confirmed', 'different:current_password', Password::defaults()]]);
        $r->user()->update(['password' => $d['password']]);
        $r->user()->tokens()->delete();
        $r->session()->regenerate();
        $this->audit->log('perubahan_kata_sandi', $r->user());

        return back()->with('success', 'Kata sandi diganti. Token API lama ikut dicabut.');
    }

    public function enable2fa(Request $r)
    {
        abort_if($r->user()->two_factor_confirmed_at, 409);
        $r->user()->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32)])->save();

        return back()->with('success', 'Pindai kode QR, lalu masukkan kode enam angka untuk mengaktifkan.');
    }

    public function confirm2fa(Request $r)
    {
        $r->validate(['otp' => 'required|digits:6']);
        $u = $r->user();
        abort_unless($u->two_factor_secret && ! $u->two_factor_confirmed_at, 409);
        if (! AuthController::checkOtp($u, $r->input('otp'))) {
            return back()->withErrors(['otp' => 'Kode tidak cocok. Periksa jam pada ponsel dan server.']);
        }
        $u->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->audit->log('aktivasi_dua_langkah', $u);

        return back()->with('success', 'Verifikasi dua langkah aktif.');
    }

    public function disable2fa(Request $r)
    {
        $r->validate(['current_password' => 'required|string']);
        if (! Hash::check($r->input('current_password'), $r->user()->password)) {
            return back()->withErrors(['current_password' => 'Kata sandi tidak cocok.']);
        }
        $r->user()->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();
        $this->audit->log('penonaktifan_dua_langkah', $r->user());

        return back()->with('success', 'Verifikasi dua langkah dinonaktifkan.');
    }

    public function createToken(Request $r)
    {
        abort_unless($r->user()->isStaff(), 403);
        $d = $r->validate(['token_name' => 'required|string|max:60', 'days' => 'required|integer|min:1|max:365']);
        $t = $r->user()->createToken($d['token_name'], ['*'], now()->addDays((int) $d['days']));
        $this->audit->log('pembuatan_kunci_api', $r->user(), after: ['nama' => $d['token_name']]);

        return back()->with('api_token_once', $t->plainTextToken);
    }

    public function deleteToken(Request $r, int $id)
    {
        $r->user()->tokens()->whereKey($id)->delete();
        $this->audit->log('pencabutan_kunci_api', $r->user());

        return back()->with('success', 'Token dicabut.');
    }

    public function notifications(Request $r)
    {
        return view('account.notifications', ['rows' => $r->user()->notifications()->paginate(25)]);
    }

    public function unread(Request $r)
    {
        return response()->json(['count' => $r->user()->unreadNotifications()->count(), 'latest' => $r->user()->unreadNotifications()->limit(5)->get()->map(fn ($n) => ['title' => $n->data['title'], 'body' => $n->data['body'], 'url' => route('notifications.open', $n->id)])]);
    }

    public function openNotification(Request $r, string $id)
    {
        $n = $r->user()->notifications()->findOrFail($id);
        $n->markAsRead();
        $url = (string) ($n->data['url'] ?? '');

        return str_starts_with($url, '/') && ! str_starts_with($url, '//') ? redirect($url) : redirect()->route('notifications');
    }

    public function readAll(Request $r)
    {
        $r->user()->unreadNotifications->markAsRead();

        return back();
    }
}
