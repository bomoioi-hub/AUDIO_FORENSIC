<?php

namespace App\Http\Controllers;

use App\Models\Registration;
use App\Services\RegistrationService;
use Illuminate\Http\Request;

class RegistrationAdminController extends Controller
{
    public function index(Request $r)
    {
        $q = trim((string) $r->query('q'));

        return view('registrations.index', ['q' => $q, 'rows' => Registration::with('applicant', 'case')->withCount('consents')
            ->when($q, fn ($x) => $x->where(fn ($w) => $w->where('registration_number', 'like', "%$q%")->orWhereHas('applicant', fn ($a) => $a->where('full_name', 'like', "%$q%")->orWhere('institution_name', 'like', "%$q%"))))
            ->latest('id')->paginate(20)->withQueryString()]);
    }

    public function show(Registration $registration)
    {
        return view('registrations.show', ['reg' => $registration->load('applicant.institution', 'case.evidences.file', 'consents', 'accessToken', 'privacyRequests')]);
    }

    /** Petugas menerbitkan kode baru setelah memastikan identitas pemohon di luar sistem. */
    public function reissue(Registration $registration, RegistrationService $service)
    {
        return back()->with('new_code_once', $service->reissue($registration));
    }
}
