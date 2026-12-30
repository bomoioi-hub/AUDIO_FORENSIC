<?php

namespace App\Http\Controllers;

use App\Models\PrivacyRequest;
use App\Services\Audit;
use Illuminate\Http\Request;

class PrivacyController extends Controller
{
    public function index()
    {
        return view('privacy.index', ['rows' => PrivacyRequest::with('registration.applicant', 'registration.case', 'handler')->latest('id')->paginate(20)]);
    }

    public function update(Request $r, PrivacyRequest $privacyRequest, Audit $audit)
    {
        $d = $r->validate(['status' => 'required|in:proses,selesai,ditolak', 'response' => 'required|string|min:5|max:3000']);
        $privacyRequest->update($d + ['handled_by' => auth()->id(), 'handled_at' => now()]);
        $audit->log('penanganan_privasi', $privacyRequest, after: ['status' => $d['status']]);

        return back()->with('success', 'Tanggapan disimpan dan dapat dilihat pemohon.');
    }
}
