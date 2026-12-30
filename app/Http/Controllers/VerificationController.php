<?php

namespace App\Http\Controllers;

use App\Models\Registration;
use App\Models\ReportVerification;
use App\Services\Audit;
use Illuminate\Http\Request;

/** Halaman tujuan QR. Tidak pernah memuat nama pemohon, isi percakapan, atau barang bukti. */
class VerificationController extends Controller
{
    public function registration(Registration $registration)
    {
        return view('public.verify-registration', ['reg' => $registration->load('case')]);
    }

    public function report(ReportVerification $verification)
    {
        $verification->increment('check_count', 1, ['last_checked_at' => now()]);

        return view('public.verify-report', ['v' => $verification->load('report', 'reportVersion')]);
    }

    public function hash(Request $r, ReportVerification $verification, Audit $audit)
    {
        $this->authorize('view', $verification->report);
        $r->validate(['file' => 'required_without:sha256|file|max:102400', 'sha256' => ['required_without:file', 'nullable', 'regex:/^[0-9a-fA-F]{64}$/']]);
        $hash = $r->hasFile('file') ? hash_file('sha256', $r->file('file')->getRealPath()) : strtolower($r->input('sha256'));
        $v = $verification->report->versions()->where('sha256', $hash)->first();
        $audit->log('verifikasi_pdf', $verification->report, after: ['cocok' => (bool) $v], status: $v ? 'berhasil' : 'gagal');

        return back()->with($v ? 'success' : 'error', $v ? "Hash cocok dengan laporan versi {$v->version} yang diterbitkan sistem." : 'Hash tidak cocok dengan versi mana pun dari laporan ini. Berkas mungkin sudah berubah.');
    }
}
