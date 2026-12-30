<?php

namespace App\Http\Controllers;

use App\Exceptions\InvalidAudio;
use App\Models\CaseAssignment;
use App\Models\CustodyLog;
use App\Models\ForensicCase;
use App\Models\InstitutionSetting;
use App\Models\User;
use App\Services\AnalysisPipeline;
use App\Services\Audit;
use App\Services\Custody;
use App\Services\EvidenceVault;
use App\Services\Notifier;
use App\Services\Settings;
use App\Services\UploadStore;
use App\Support\Labels;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CaseController extends Controller
{
    public function __construct(private Audit $audit, private Notifier $notify) {}

    /** Batasi daftar kasus sesuai hak pengguna; dipakai juga oleh daftar barang bukti dan laporan. */
    public static function visible($q, User $u)
    {
        if ($u->hasPermission('cases.view_all')) {
            return $q;
        }

        return $q->where(fn ($w) => $w->whereHas('assignments', fn ($a) => $a->where('user_id', $u->id))
            ->when($u->hasPermission('reports.view_approved'), fn ($x) => $x->orWhereHas('reports', fn ($r) => $r->whereIn('status', ['disetujui', 'terbit']))));
    }

    public function index(Request $r)
    {
        $f = $r->validate(['q' => 'nullable|string|max:100', 'status' => ['nullable', Rule::in(array_keys(Labels::CASE_STATUS))], 'priority' => ['nullable', Rule::in(array_keys(Labels::PRIORITY))]]);
        $q = $f['q'] ?? null;

        return view('cases.index', ['f' => $f, 'rows' => self::visible(ForensicCase::query(), $r->user())->with('applicant', 'registration', 'assignments.user')->withCount('evidences')
            ->when($q, fn ($x) => $x->where(fn ($w) => $w->where('case_number', 'like', "%$q%")->orWhere('title', 'like', "%$q%")->orWhereHas('applicant', fn ($a) => $a->where('full_name', 'like', "%$q%")->orWhere('institution_name', 'like', "%$q%"))))
            ->when($f['status'] ?? null, fn ($x, $v) => $x->where('status', $v))->when($f['priority'] ?? null, fn ($x, $v) => $x->where('priority', $v))->latest('id')->paginate(20)->withQueryString()]);
    }

    public function show(Request $r, ForensicCase $case)
    {
        $this->authorize('view', $case);
        $case->load('applicant', 'registration.consents', 'evidences.file', 'evidences.pipeline', 'assignments.user', 'histories.user', 'reports.author', 'reviewNotes.user');

        return view('cases.show', ['case' => $case, 'custody' => $case->custodyLogs()->with('evidence')->latest('id')->paginate(25, pageName: 'coc'), 'next' => Labels::CASE_MANUAL[$case->status] ?? [],
            'people' => $r->user()->can('cases.assign') ? ['utama' => $e = User::withPermission('exam.perform')->orderBy('name')->get(), 'pendamping' => $e, 'reviewer' => User::withPermission('reports.review')->orderBy('name')->get()] : null]);
    }

    public function update(Request $r, ForensicCase $case)
    {
        $this->authorize('update', $case);
        $d = $r->validate(['title' => 'required|string|max:200', 'description' => 'nullable|string|max:5000', 'purpose' => 'nullable|string|max:2000', 'notes' => 'nullable|string|max:5000',
            'confidentiality' => ['required', Rule::in(array_keys(Labels::CONFIDENTIALITY))], 'priority' => ['required', Rule::in(array_keys(Labels::PRIORITY))], 'received_at' => 'nullable|date', 'examined_at' => 'nullable|date']);
        $before = $case->only(array_keys($d));
        $case->update($d);
        $this->audit->log('perubahan_kasus', $case, $before, $case->only(array_keys($d)));

        return back()->with('success', 'Data kasus disimpan.');
    }

    public function status(Request $r, ForensicCase $case)
    {
        $this->authorize('view', $case);
        $d = $r->validate(['status' => ['required', Rule::in(Labels::CASE_MANUAL[$case->status] ?? [])], 'note' => 'nullable|string|max:500']);
        abort_unless($r->user()->can(in_array('diarsipkan', [$d['status'], $case->status], true) ? 'cases.archive' : 'cases.manage'), 403);
        if ($d['status'] === 'ditolak' && ! ($d['note'] ?? null)) {
            throw ValidationException::withMessages(['note' => 'Penolakan harus disertai alasan.']);
        }
        $from = $case->status;
        DB::transaction(function () use ($case, $d, $from) {
            $case->moveTo($d['status'], $d['note'] ?? null);
            $case->update(['archived_at' => $d['status'] === 'diarsipkan' ? now() : null]);
            if ($d['status'] === 'diarsipkan') {
                $case->evidences->each(fn ($e) => app(Custody::class)->record($case, $e, 'pengarsipan', ['purpose' => $d['note'] ?? 'Kasus diarsipkan']));
            }
            $this->audit->log('perubahan_kasus', $case, ['status' => $from], ['status' => $d['status']]);
        });

        return back()->with('success', 'Status kasus menjadi '.Labels::get('CASE_STATUS', $d['status']).'.');
    }

    public function assign(Request $r, ForensicCase $case)
    {
        $d = $r->validate(['user_id' => 'required|integer|exists:users,id', 'role' => ['required', Rule::in(array_keys(Labels::ASSIGNMENT))]]);
        $u = User::where('is_active', true)->findOrFail($d['user_id']);
        $other = $case->assignments()->where('user_id', $u->id)->first();
        $problem = match (true) {
            ! $u->hasPermission($d['role'] === 'reviewer' ? 'reports.review' : 'exam.perform') => 'Pengguna ini tidak memiliki hak akses untuk peran tersebut.',
            (bool) $other => 'Pengguna ini sudah bertugas pada kasus ini sebagai '.mb_strtolower(Labels::get('ASSIGNMENT', $other->role)).'. Pemeriksa dan reviewer harus orang yang berbeda.',
            default => null,
        };
        if ($problem) {
            throw ValidationException::withMessages(['user_id' => $problem]);
        }
        DB::transaction(function () use ($case, $u, $d) {
            if ($d['role'] === 'utama') {
                $case->assignments()->where('role', 'utama')->update(['ended_at' => now()]);
            }
            CaseAssignment::create(['case_id' => $case->id, 'user_id' => $u->id, 'role' => $d['role'], 'assigned_by' => auth()->id()]);
            $this->audit->log('penugasan', $case, after: ['petugas' => $u->name, 'peran' => $d['role']]);
        });
        $this->notify->send([$u], 'Penugasan '.mb_strtolower(Labels::get('ASSIGNMENT', $d['role'])), $case->case_number.': '.$case->title, route('cases.show', $case, false));

        return back()->with('success', $u->name.' ditugaskan sebagai '.mb_strtolower(Labels::get('ASSIGNMENT', $d['role'])).'.');
    }

    public function unassign(ForensicCase $case, CaseAssignment $assignment)
    {
        abort_unless($assignment->case_id === $case->id && ! $assignment->ended_at, 404);
        $assignment->update(['ended_at' => now()]);
        $this->audit->log('penugasan_berakhir', $case, after: ['petugas' => $assignment->user->name, 'peran' => $assignment->role]);

        return back()->with('success', 'Penugasan diakhiri.');
    }

    /** Izin melihat hasil bagi pemohon, terpisah dari status kasus. */
    public function release(Request $r, ForensicCase $case)
    {
        $this->authorize('view', $case);
        abort_unless($r->user()->can('cases.manage'), 403);
        $on = ! $case->results_released_at;
        $case->update(['results_released_at' => $on ? now() : null]);
        $this->audit->log($on ? 'pembukaan_hasil' : 'penutupan_hasil', $case);
        if ($on) {
            $this->notify->applicant($case, 'Hasil dapat dilihat', 'Hasil pemeriksaan '.$case->case_number.' telah dibuka untuk Anda.');
        }

        return back()->with('success', $on ? 'Pemohon sekarang dapat melihat hasil.' : 'Akses pemohon ke hasil ditutup.');
    }

    public function addEvidence(Request $r, ForensicCase $case, UploadStore $uploads, EvidenceVault $vault, AnalysisPipeline $pipeline, Settings $s)
    {
        $this->authorize('update', $case);
        $r->validate(['audio' => 'required|file', 'source' => 'nullable|string|max:300', 'description' => 'nullable|string|max:3000']);
        try {
            $u = $uploads->direct('petugas-'.$r->user()->id, $r->file('audio'));
        } catch (InvalidAudio $e) {
            throw ValidationException::withMessages(['audio' => $e->getMessage()]);
        }
        $ev = DB::transaction(function () use ($case, $u, $vault, $r) {
            $ev = $vault->store($case, $u, $r->user()->name, $r->user()->institution?->name ?? InstitutionSetting::current()->name, $r->only('source', 'description'));
            $this->audit->log('upload_audio', $ev);

            return $ev;
        });
        if ($s->bool('auto_process')) {
            $pipeline->start($ev);
        }

        return back()->with('success', "Barang bukti {$ev->evidence_number} ditambahkan.");
    }

    public function custody(Request $r, ForensicCase $case, Custody $custody)
    {
        $this->authorize('view', $case);
        $d = $r->validate(['activity' => ['required', Rule::in([...Labels::CUSTODY_MANUAL, 'koreksi'])], 'evidence_id' => ['nullable', Rule::exists('evidences', 'id')->where('case_id', $case->id)], 'purpose' => 'required|string|max:300',
            'handed_by' => 'nullable|required_if:activity,penyerahan,pengembalian|string|max:150', 'received_by' => 'nullable|required_if:activity,penyerahan,pengembalian|string|max:150', 'notes' => 'nullable|required_if:activity,koreksi|string|max:3000',
            'corrects_id' => ['nullable', 'required_if:activity,koreksi', Rule::exists('evidence_custody_logs', 'id')->where('case_id', $case->id)], 'occurred_at' => 'nullable|date|before_or_equal:now']);
        $e = isset($d['evidence_id']) ? $case->evidences()->find($d['evidence_id']) : (isset($d['corrects_id']) ? CustodyLog::find($d['corrects_id'])->evidence : null);
        unset($d['evidence_id']);
        $log = $custody->record($case, $e, $d['activity'], array_filter($d));
        $this->audit->log('pencatatan_custody', $log, after: ['aktivitas' => $d['activity']]);

        return back()->with('success', 'Catatan chain of custody ditambahkan.');
    }
}
