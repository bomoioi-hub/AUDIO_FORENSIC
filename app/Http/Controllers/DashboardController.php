<?php

namespace App\Http\Controllers;

use App\Models\AnalysisJob;
use App\Models\Applicant;
use App\Models\CaseAssignment;
use App\Models\Evidence;
use App\Models\EvidenceDerivative;
use App\Models\EvidenceFile;
use App\Models\ForensicCase;
use App\Models\Institution;
use App\Models\Registration;
use App\Models\Report;
use App\Models\User;
use App\Services\Health;
use App\Support\Labels;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DashboardController extends Controller
{
    public function __invoke(Request $r, Health $health)
    {
        $jobs = AnalysisJob::where('type', 'pipeline')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $reports = Report::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $months = collect(range(11, 0))->map(fn ($i) => now()->startOfMonth()->subMonths($i));
        $perMonth = fn ($table, $col) => DB::table($table)->selectRaw("date_format($col, '%Y-%m') as m, count(*) as n")->where($col, '>=', $months->first())->groupBy('m')->pluck('n', 'm');
        $reg = $perMonth('user_registrations', 'submitted_at');
        $rep = $perMonth('reports', 'published_at');
        $pairs = fn ($q) => ['labels' => $q->keys()->all(), 'values' => $q->values()->map(fn ($v) => (float) $v)->all()];

        return view('dashboard', [
            'cards' => [
                'Kasus' => ForensicCase::count(), 'Registrasi' => Registration::count(), 'Barang bukti' => Evidence::count(), 'Durasi audio' => (float) EvidenceFile::sum('duration'),
                'Institusi' => Institution::count(), 'Pemohon' => Applicant::count(), 'Akun petugas' => User::whereHas('roles', fn ($q) => $q->where('name', '!=', 'applicant'))->count(), 'Pemeriksaan' => (int) $jobs->sum(),
            ],
            'jobs' => $jobs, 'reports' => $reports, 'storage' => ['original' => (int) EvidenceFile::whereIn('evidence_id', Evidence::whereNull('purged_at')->select('id'))->sum('size'), 'derived' => (int) EvidenceDerivative::sum('size'), 'free' => disk_free_space(Storage::path('')) ?: 0],
            'health' => $health->all(),
            'charts' => [
                'monthly' => ['labels' => $months->map(fn ($m) => $m->locale('id')->translatedFormat('M Y'))->all(), 'registrasi' => $months->map(fn ($m) => (int) ($reg[$m->format('Y-m')] ?? 0))->all(), 'laporan' => $months->map(fn ($m) => (int) ($rep[$m->format('Y-m')] ?? 0))->all()],
                'institution' => $pairs(Applicant::selectRaw('institution_name, count(*) as n')->groupBy('institution_name')->orderByDesc('n')->limit(8)->pluck('n', 'institution_name')),
                'format' => $pairs(EvidenceFile::selectRaw('upper(extension) as x, count(*) as n')->groupBy('x')->orderByDesc('n')->pluck('n', 'x')),
                'status' => $pairs(ForensicCase::selectRaw('status, count(*) as n')->groupBy('status')->orderByDesc('n')->pluck('n', 'status')->mapWithKeys(fn ($n, $s) => [Labels::get('CASE_STATUS', $s) => $n])),
                'duration' => $pairs(AnalysisJob::where(['type' => 'pipeline', 'status' => 'completed'])->with('evidence')->latest('id')->limit(12)->get()->reverse()->mapWithKeys(fn ($j) => [$j->evidence->evidence_number => $j->started_at->diffInSeconds($j->finished_at, true)])),
                'workload' => $pairs(CaseAssignment::whereNull('ended_at')->whereIn('role', ['utama', 'pendamping'])->whereHas('case', fn ($q) => $q->whereNotIn('status', ['selesai', 'diarsipkan', 'ditolak']))->with('user')->get()->groupBy('user.name')->map->count()->sortDesc()->take(10)),
            ],
            'mine' => ForensicCase::whereHas('assignments', fn ($q) => $q->where('user_id', $r->user()->id))->whereNotIn('status', ['selesai', 'diarsipkan', 'ditolak'])->with('applicant')->latest('updated_at')->limit(6)->get(),
        ]);
    }
}
