<?php

namespace App\Http\Controllers;

use App\Models\Registration;
use App\Services\ApplicantAccess;
use App\Services\Audit;
use App\Services\Notifier;
use App\Support\Format;
use App\Support\Labels;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StatusController extends Controller
{
    public function __construct(private ApplicantAccess $access) {}

    public function form()
    {
        return view('public.status-form', ['open' => Registration::whereIn('id', $this->access->ids(auth()->user()))->with('case')->latest('id')->get()]);
    }

    public function open(Request $r)
    {
        $d = $r->validate(['registration_number' => 'required|string|max:30', 'access_code' => 'required|string|max:40']);
        [$reg, $error] = $this->access->attempt($d['registration_number'], $d['access_code'], (string) $r->ip());

        return $reg ? redirect()->route('status.show', $reg) : back()->withInput($r->only('registration_number'))->withErrors(['access_code' => $error]);
    }

    public function close()
    {
        $this->access->revoke();

        return redirect()->route('landing')->with('success', 'Akses pemeriksaan pada peramban ini telah ditutup.');
    }

    public function show(Registration $registration)
    {
        if (! $this->access->owns(auth()->user(), $registration->case)) {
            return redirect()->route('status.form')->with('error', 'Masukkan nomor registrasi dan kode akses untuk membuka halaman ini.');
        }

        return view('public.status', ['reg' => $registration->load('applicant', 'case.evidences.file', 'case.histories', 'privacyRequests'), 'data' => $this->payload($registration), 'report' => $registration->case->reports()->where('status', 'terbit')->first()]);
    }

    public function data(Registration $registration)
    {
        abort_unless($this->access->owns(auth()->user(), $registration->case), 403);

        return response()->json($this->payload($registration));
    }

    public function privacy(Request $r, Registration $registration, Audit $audit, Notifier $notify)
    {
        abort_unless($this->access->owns(auth()->user(), $registration->case), 403);
        $d = $r->validate(['type' => ['required', Rule::in(array_keys(Labels::PRIVACY_TYPE))], 'message' => 'required|string|min:10|max:3000']);
        $p = $registration->privacyRequests()->create($d);
        $audit->log('permintaan_privasi', $p, after: ['jenis' => $d['type']], actor: 'Pemohon '.$registration->registration_number);
        $notify->permission('privacy.manage', 'Permintaan privasi baru', $registration->registration_number, route('privacy.index', [], false));

        return back()->with('success', 'Permintaan Anda telah dicatat dan akan ditangani petugas.');
    }

    /** Hanya keadaan sebenarnya dari database. Persentase null berarti tidak dapat diukur. */
    private function payload(Registration $reg): array
    {
        $case = $reg->case()->with('evidences.file')->first();

        return ['status' => $case->status, 'status_label' => Labels::get('CASE_STATUS', $case->status), 'tone' => Labels::tone($case->status), 'released' => (bool) $case->results_released_at,
            'evidences' => $case->evidences->map(function ($e) use ($case) {
                $j = $e->pipeline;
                $done = $j?->status === 'completed';
                $current = $j ? collect($j->stages)->firstWhere('status', 'running') : null;
                $eta = null;
                if ($j?->status === 'running' && ($current['progress'] ?? 0) > 0.05 && ! empty($current['started_at'])) {
                    $eta = (int) round(now()->diffInSeconds($current['started_at'], true) * (1 - $current['progress']) / $current['progress']);
                }

                return ['number' => $e->evidence_number, 'name' => $e->file->original_name, 'duration' => Format::time($e->file->duration), 'job' => $j ? [
                    'status' => $j->status, 'label' => Labels::get('JOB_STATUS', $j->status), 'tone' => Labels::tone($j->status), 'progress' => $j->progress, 'started_at' => $j->started_at?->toIso8601String(), 'finished_at' => $j->finished_at?->toIso8601String(),
                    'started' => Format::date($j->started_at), 'elapsed' => $j->started_at ? (int) $j->started_at->diffInSeconds($j->finished_at ?? now(), true) : null, 'stage_eta' => $eta, 'waiting' => $j->isActive() && $j->attempts > 0,
                    'error' => $j->status === 'failed' ? 'Sebagian proses gagal dan akan ditangani petugas.' : null,
                    'stages' => [...array_map(fn ($s) => ['label' => $s['label'], 'status' => $s['status'], 'progress' => $s['progress']], $j->stages),
                        ['label' => 'Menunggu validasi', 'status' => $case->status === 'selesai' ? 'completed' : ($done ? 'running' : 'pending'), 'progress' => null],
                        ['label' => 'Selesai', 'status' => $case->status === 'selesai' ? 'completed' : 'pending', 'progress' => null]],
                ] : null];
            })->all()];
    }
}
