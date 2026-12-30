<?php

namespace App\Http\Controllers;

use App\Models\Evidence;
use App\Models\ModelEvaluation;
use App\Models\TranscriptionRevision;
use App\Services\Audit;
use App\Services\Metrics;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class EvaluationController extends Controller
{
    public function index(Request $r)
    {
        return view('evaluations.index', ['rows' => ModelEvaluation::with('evidence', 'author')->latest('id')->paginate(20),
            'evidences' => Evidence::whereHas('case', fn ($c) => CaseController::visible($c, $r->user()))->whereHas('transcription')->with('file')->latest('id')->limit(200)->get()]);
    }

    public function store(Request $r, Audit $audit)
    {
        $d = $r->validate(['task' => 'required|in:transkripsi,diarization,manipulasi', 'dataset' => 'required|string|max:150', 'dataset_version' => 'required|string|max:50', 'reference' => 'required|string|max:200000',
            'evidence_uuid' => 'nullable|required_unless:task,manipulasi|uuid', 'model' => 'nullable|required_if:task,manipulasi|string|max:100', 'model_version' => 'nullable|string|max:100']);
        $row = ['task' => $d['task'], 'dataset' => $d['dataset'], 'dataset_version' => $d['dataset_version'], 'created_by' => auth()->id()];
        if ($d['task'] === 'manipulasi') {
            $m = Metrics::classification($this->parse($d['reference'], fn ($c) => count($c) === 2 && in_array($c[0], ['0', '1'], true) && in_array($c[1], ['0', '1'], true) ? [$c[0] === '1', $c[1] === '1'] : null, 'acuan,prediksi dengan nilai 0 atau 1'));
            $row += ['model' => $d['model'], 'model_version' => $d['model_version'] ?? null, 'parameters' => []];
        } else {
            $e = Evidence::where('uuid', $d['evidence_uuid'])->firstOrFail();
            Gate::authorize('staffView', $e);
            $t = $e->transcription;
            if ($d['task'] === 'transkripsi') {
                abort_unless($t, 422, 'Transkripsi belum tersedia.');
                // Yang dinilai adalah keluaran mentah model, bukan teks yang sudah dikoreksi pemeriksa.
                $hyp = collect($t->raw_result['segments'])->pluck('text')->implode(' ');
                if (count(explode(' ', $d['reference'])) > 8000) {
                    throw ValidationException::withMessages(['reference' => 'Teks acuan maksimum 8.000 kata per evaluasi.']);
                }
                $wer = Metrics::wer($d['reference'], $hyp);
                $m = $wer === null ? null : ['wer' => $wer, 'cer' => mb_strlen($d['reference']) <= 12000 ? Metrics::cer($d['reference'], $hyp) : null, 'waktu_proses_detik' => (float) $t->processing_seconds, 'real_time_factor' => (float) $t->real_time_factor, 'jumlah_segmen' => count($t->raw_result['segments']),
                    'koreksi_pemeriksa' => TranscriptionRevision::where('field', 'teks')->whereIn('segment_id', $t->segments()->select('id'))->count()];
                $row += ['model' => "{$t->engine} {$t->model}", 'model_version' => $t->raw_result['versions']['faster-whisper'] ?? null, 'parameters' => $t->parameters];
            } else {
                $h = $e->result('diarization') ?? throw ValidationException::withMessages(['evidence_uuid' => 'Diarization belum tersedia untuk barang bukti ini.']);
                $ref = $this->parse($d['reference'], fn ($c) => count($c) === 3 && is_numeric($c[0]) && is_numeric($c[1]) && $c[1] > $c[0] && $c[1] < 172800 ? [(float) $c[0], (float) $c[1], $c[2]] : null, 'mulai,selesai,pembicara dalam detik');
                $m = Metrics::der($ref, array_map(fn ($s) => [$s['start'], $s['end'], (string) $s['speaker']], $h->data['segments']));
                $row += ['model' => $h->data['engine'], 'model_version' => $h->job->parameters()->where('module', 'diarization')->latest('id')->first()?->versions['sherpa-onnx'] ?? null, 'parameters' => $h->data['parameters']];
            }
            $row['evidence_id'] = $e->id;
        }
        if ($m === null) {
            throw ValidationException::withMessages(['reference' => 'Evaluasi belum dapat dilakukan karena kebenaran acuan kosong atau tidak valid.']);
        }
        $ev = ModelEvaluation::create($row + ['metrics' => $m]);
        $audit->log('evaluasi_model', $ev, after: ['tugas' => $d['task'], 'dataset' => $d['dataset']]);

        return back()->with('success', 'Evaluasi disimpan.');
    }

    private function parse(string $text, callable $row, string $format): array
    {
        $out = [];
        foreach (preg_split('/\R/', trim($text)) as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            $out[] = $row(array_map('trim', explode(',', $line))) ?? throw ValidationException::withMessages(['reference' => 'Baris '.($i + 1)." tidak sesuai format $format."]);
        }

        return $out;
    }
}
