<?php

namespace App\Http\Controllers;

use App\Exceptions\ActionError;
use App\Models\AnalysisJob;
use App\Models\AudioAnnotation;
use App\Models\Evidence;
use App\Models\Speaker;
use App\Models\TranscriptionSegment;
use App\Services\AnalysisPipeline;
use App\Services\Assistant;
use App\Services\Audit;
use App\Support\Labels;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Tindakan pemeriksa atas satu barang bukti. */
class ExaminationController extends Controller
{
    public function __construct(private Audit $audit) {}

    public function run(Request $r, Evidence $evidence, AnalysisPipeline $pipeline)
    {
        Gate::authorize('examine', $evidence);
        $dur = $evidence->file->duration;
        $range = ['start' => ['numeric', 'min:0', "max:$dur"], 'end' => ['numeric', 'gt:start', 'max:'.ceil($dur + 1)]];
        $type = $r->validate(['type' => ['required', Rule::in(array_keys(AnalysisPipeline::TYPES))]])['type'];
        $ai = ['model' => 'sometimes|in:tiny,base,small,medium,large-v3,large-v3-turbo', 'device' => 'sometimes|in:auto,cpu,cuda', 'mode' => 'sometimes|in:low_memory,balanced,high_performance', 'language' => ['sometimes', Rule::in(['auto', ...array_keys(Labels::LANGUAGE)])],
            'num_speakers' => 'sometimes|integer|min:0|max:20', 'threshold' => 'sometimes|numeric|min:0.1|max:0.95'];
        $tech = ['silence_threshold_db' => 'sometimes|numeric|min:-90|max:-10', 'silence_min_duration' => 'sometimes|numeric|min:0.05|max:60', 'background_change_db' => 'sometimes|numeric|min:2|max:30'];
        $o = match ($type) {
            'spectrogram' => ['region' => array_map(fn ($v) => 0 + $v, $r->validate(['start' => ['required', ...$range['start']], 'end' => ['required', ...$range['end']], 'fmin' => 'required|numeric|min:0|max:90000', 'fmax' => 'required|numeric|gt:fmin|max:96000', 'n_fft' => 'required|in:512,1024,2048,4096,8192']))],
            'segment' => $r->validate(['start' => ['required', ...$range['start']], 'end' => ['required', ...$range['end']]]),
            'enhance' => ['filters' => $this->filters($r)],
            default => $r->validate($ai + $tech),
        };
        if ($type === 'segment' && $o['end'] - $o['start'] < 0.05) {
            throw ValidationException::withMessages(['end' => 'Rentang terlalu pendek.']);
        }
        $job = $pipeline->start($evidence, $type, $o);
        if ($evidence->case->status === 'menunggu_pemeriksa') {
            $evidence->case->moveTo('pemeriksaan', 'Pemeriksa menjalankan analisis');
            $evidence->case->update(['examined_at' => $evidence->case->examined_at ?? now()]);
        }

        return $r->expectsJson() ? response()->json($this->jobData($job), 202) : back()->with('success', AnalysisPipeline::TYPES[$type].' masuk antrean.');
    }

    public function job(Evidence $evidence, AnalysisJob $job)
    {
        Gate::authorize('staffView', $evidence);

        return response()->json($this->jobData($job));
    }

    private function jobData(AnalysisJob $j): array
    {
        return ['id' => $j->uuid, 'type' => $j->type, 'label' => AnalysisPipeline::TYPES[$j->type], 'status' => $j->status, 'status_label' => Labels::get('JOB_STATUS', $j->status), 'progress' => $j->progress, 'error' => $j->status === 'failed' ? $j->error_message : null,
            'stage' => collect($j->stages)->firstWhere('status', 'running')['label'] ?? null];
    }

    private function filters(Request $r): array
    {
        $rows = $r->validate(['filters' => 'required|array|min:1|max:10', 'filters.*.type' => 'required|in:noise_reduction,high_pass,low_pass,band_pass,normalize,volume,equalizer,hum_removal,voice_enhancement', 'filters.*.frequency' => 'nullable|required_if:filters.*.type,high_pass,low_pass,band_pass,equalizer|numeric|min:5|max:96000',
            'filters.*.frequency_high' => 'nullable|required_if:filters.*.type,band_pass|numeric|min:10|max:96000', 'filters.*.gain_db' => 'nullable|required_if:filters.*.type,volume,equalizer|numeric|min:-40|max:40', 'filters.*.q' => 'nullable|numeric|min:0.1|max:50',
            'filters.*.strength' => 'nullable|numeric|min:0|max:1', 'filters.*.target_db' => 'nullable|numeric|min:-30|max:0'])['filters'];
        foreach ($rows as $f) {
            if ($f['type'] === 'band_pass' && $f['frequency_high'] <= $f['frequency']) {
                throw ValidationException::withMessages(['filters' => 'Batas atas band pass harus lebih besar dari batas bawah.']);
            }
        }

        return array_values(array_map(fn ($f) => array_map(fn ($v) => is_numeric($v) ? (float) $v : $v, array_filter($f, fn ($v) => $v !== null && $v !== '')), $rows));
    }

    public function segment(Request $r, Evidence $evidence, int $segment)
    {
        Gate::authorize('validateTranscript', $evidence);
        $s = $this->findSegment($evidence, $segment);
        $d = $r->validate(['text' => 'sometimes|required|string|max:5000', 'speaker_id' => ['sometimes', 'nullable', Rule::exists('speakers', 'id')->where('evidence_id', $evidence->id)->where('is_current', true)->whereNull('merged_into_id')], 'reason' => 'nullable|string|max:300']);
        DB::transaction(function () use ($s, $d, $evidence) {
            if (isset($d['text']) && trim($d['text']) !== $s->text) {
                $s->revisions()->create(['user_id' => auth()->id(), 'field' => 'teks', 'old_value' => $s->text, 'new_value' => trim($d['text']), 'reason' => $d['reason'] ?? null]);
                $s->fill(['text' => trim($d['text']), 'is_edited' => true, 'kind' => match (trim($d['text'])) {
                    Labels::UNCLEAR => 'unclear', Labels::NO_SPEECH => 'no_speech', default => 'speech'
                }]);
            }
            if (array_key_exists('speaker_id', $d) && (int) $d['speaker_id'] !== (int) $s->speaker_id) {
                $s->revisions()->create(['user_id' => auth()->id(), 'field' => 'pembicara', 'old_value' => $s->speaker?->label, 'new_value' => Speaker::find($d['speaker_id'])?->label, 'reason' => $d['reason'] ?? null]);
                $s->speaker_id = $d['speaker_id'];
            }
            if ($s->isDirty()) {
                $s->save();
                $s->transcription->update(['validated_at' => null, 'validated_by' => null]); // koreksi baru membatalkan validasi lama
                $this->audit->log('koreksi_transkripsi', $evidence, after: ['segmen' => $s->id]);
            }
        });
        $s->refresh()->load('speaker');

        return response()->json(['id' => $s->id, 'text' => $s->text, 'kind' => $s->kind, 'is_edited' => $s->is_edited, 'speaker' => $s->speaker?->only('id', 'label', 'color')]);
    }

    public function revisions(Evidence $evidence, int $segment)
    {
        Gate::authorize('staffView', $evidence);
        $s = $this->findSegment($evidence, $segment);

        return response()->json(['raw' => $s->raw_text, 'avg_logprob' => $s->avg_logprob, 'no_speech_prob' => $s->no_speech_prob, 'words' => $s->words()->get(['word', 'start_time', 'end_time', 'probability']),
            'revisions' => $s->revisions()->with('user')->latest('id')->get()->map(fn ($v) => ['user' => $v->user->name, 'at' => $v->created_at->format('d-m-Y H:i'), 'field' => $v->field, 'old' => $v->old_value, 'new' => $v->new_value, 'reason' => $v->reason])]);
    }

    public function validateTranscript(Evidence $evidence)
    {
        Gate::authorize('validateTranscript', $evidence);
        $t = $evidence->transcription ?? throw new ActionError('Belum ada transkripsi untuk divalidasi.');
        $t->update(['validated_at' => now(), 'validated_by' => auth()->id()]);
        $this->audit->log('validasi_transkripsi', $evidence, after: ['koreksi' => $t->segments()->where('is_edited', true)->count()]);

        return back()->with('success', 'Transkripsi dinyatakan tervalidasi atas nama Anda.');
    }

    public function speaker(Request $r, Evidence $evidence, int $speaker)
    {
        Gate::authorize('examine', $evidence);
        $s = $evidence->speakers()->findOrFail($speaker);
        $d = $r->validate(['label' => ['required', 'string', 'max:100', Rule::unique('speakers', 'label')->where('evidence_id', $evidence->id)->where('is_current', true)->whereNull('merged_into_id')->ignore($s->id)], 'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'identity_basis' => 'nullable|string|max:500']);
        // Label netral boleh tanpa dasar; selain itu label dianggap identitas dan harus punya alasan.
        if (! preg_match('/^(speaker|pembicara|suara|penutur)\s+[\p{L}\d]{1,3}$/iu', $d['label']) && mb_strlen(trim($d['identity_basis'] ?? '')) < 10) {
            throw ValidationException::withMessages(['identity_basis' => 'Label yang menunjuk seseorang harus disertai dasar identifikasi yang sah. Diarization tidak membuktikan identitas.']);
        }
        $before = $s->only('label', 'identity_basis');
        $s->update($d + ['validated_by' => auth()->id()]);
        $this->audit->log('perubahan_pembicara', $evidence, $before, $s->only('label', 'identity_basis'));

        return back()->with('success', 'Label pembicara disimpan.');
    }

    public function mergeSpeakers(Request $r, Evidence $evidence)
    {
        Gate::authorize('examine', $evidence);
        $d = $r->validate(['from' => 'required|integer|different:into', 'into' => 'required|integer']);
        $from = $evidence->speakers()->findOrFail($d['from']);
        $into = $evidence->speakers()->findOrFail($d['into']);
        DB::transaction(function () use ($from, $into, $evidence) {
            $from->segments()->update(['speaker_id' => $into->id]);
            TranscriptionSegment::where('speaker_id', $from->id)->update(['speaker_id' => $into->id]);
            $from->update(['merged_into_id' => $into->id]);
            $this->audit->log('perubahan_pembicara', $evidence, ['digabung' => $from->label], ['menjadi' => $into->label]);
        });

        return back()->with('success', "{$from->label} digabung ke {$into->label}.");
    }

    /** Pindahkan bagian seorang pembicara mulai dari waktu tertentu, atau dalam rentang, ke label baru. */
    public function splitSpeaker(Request $r, Evidence $evidence)
    {
        Gate::authorize('examine', $evidence);
        $d = $r->validate(['speaker_id' => 'required|integer', 'start' => 'required|numeric|min:0', 'end' => 'required|numeric|gt:start']);
        $s = $evidence->speakers()->findOrFail($d['speaker_id']);
        $mid = '(start_time + end_time) / 2 between ? and ?';
        $n = DB::transaction(function () use ($s, $d, $evidence, $mid) {
            $no = (int) $evidence->hasMany(Speaker::class)->where('is_current', true)->max('number') + 1;
            $new = $evidence->speakers()->create(['analysis_job_id' => $s->analysis_job_id, 'number' => $no, 'original_label' => $s->original_label, 'label' => "Speaker $no", 'color' => ['#1f8a8a', '#c9772b', '#6a5acd', '#b83b5e', '#4c8c2b', '#2b6cb0', '#8d6e63', '#a0782c'][($no - 1) % 8]]);
            $n = $s->segments()->whereRaw($mid, [$d['start'], $d['end']])->update(['speaker_id' => $new->id]);
            $n += TranscriptionSegment::where('speaker_id', $s->id)->whereRaw($mid, [$d['start'], $d['end']])->update(['speaker_id' => $new->id]);
            if (! $n) {
                throw new ActionError('Tidak ada segmen pembicara itu pada rentang tersebut.');
            }
            $this->audit->log('perubahan_pembicara', $evidence, ['dipisah' => $s->label], ['label_baru' => $new->label, 'rentang' => "{$d['start']}-{$d['end']}"]);

            return $n;
        });

        return back()->with('success', "$n segmen dipindahkan ke label baru.");
    }

    public function annotate(Request $r, Evidence $evidence)
    {
        Gate::authorize('examine', $evidence);
        $d = $r->validate(['type' => ['required', Rule::in(array_keys(Labels::ANNOTATION))], 'start_time' => 'required|numeric|min:0', 'end_time' => 'required|numeric|gte:start_time|max:'.ceil($evidence->file->duration + 1), 'description' => 'required|string|min:3|max:3000',
            'attachment' => 'nullable|file|max:10240|mimes:pdf,png,jpg,jpeg,txt,docx,xlsx,csv']);
        unset($d['attachment']);
        if ($f = $r->file('attachment')) {
            $d += ['attachment_path' => $f->store('annotations'), 'attachment_name' => mb_substr(preg_replace('/[^\w\-. ]+/u', '_', $f->getClientOriginalName()), 0, 200)];
        }
        $a = AudioAnnotation::create($d + ['evidence_id' => $evidence->id, 'user_id' => auth()->id()]);
        $this->audit->log('pembuatan_anotasi', $a, after: ['jenis' => $d['type']]);

        return back()->with('success', 'Anotasi ditambahkan.');
    }

    public function validateAnnotation(Evidence $evidence, AudioAnnotation $annotation)
    {
        Gate::authorize('validateTranscript', $evidence);
        $this->owned($evidence, $annotation)->update(['status' => 'tervalidasi', 'validated_by' => auth()->id(), 'validated_at' => now()]);
        $this->audit->log('validasi_anotasi', $annotation);

        return back()->with('success', 'Anotasi divalidasi.');
    }

    /** Anotasi ditarik, bukan dihapus, sehingga jejaknya tetap ada di database. */
    public function withdrawAnnotation(Evidence $evidence, AudioAnnotation $annotation)
    {
        Gate::authorize('examine', $evidence);
        abort_unless($annotation->user_id === auth()->id() || auth()->user()->hasRole('super_admin'), 403);
        $this->owned($evidence, $annotation)->update(['withdrawn_at' => now(), 'status' => 'ditarik']);
        $this->audit->log('penarikan_anotasi', $annotation);

        return back()->with('success', 'Anotasi ditarik.');
    }

    public function attachment(Evidence $evidence, AudioAnnotation $annotation)
    {
        Gate::authorize('staffView', $evidence);
        abort_unless($this->owned($evidence, $annotation)->attachment_path && Storage::exists($annotation->attachment_path), 404);

        return Storage::download($annotation->attachment_path, $annotation->attachment_name);
    }

    public function bookmark(Request $r, Evidence $evidence)
    {
        Gate::authorize('staffView', $evidence);
        $d = $r->validate(['time' => 'required|numeric|min:0|max:'.ceil($evidence->file->duration + 1), 'label' => 'required|string|max:150']);
        $b = $evidence->bookmarks()->create($d + ['user_id' => auth()->id()]);

        return response()->json(['id' => $b->id, 'time' => (float) $b->time, 'label' => $b->label], 201);
    }

    public function deleteBookmark(Evidence $evidence, int $bookmark)
    {
        Gate::authorize('staffView', $evidence);
        $evidence->bookmarks()->where('user_id', auth()->id())->findOrFail($bookmark)->delete();

        return response()->noContent();
    }

    public function finding(Request $r, Evidence $evidence, int $finding)
    {
        Gate::authorize('examine', $evidence);
        $f = $evidence->findings()->findOrFail($finding);
        $d = $r->validate(['examiner_category' => ['required', Rule::in(array_keys(Labels::FINDING_CATEGORY))], 'examiner_note' => 'required|string|min:5|max:3000']);
        $before = $f->only('examiner_category', 'examiner_note');
        $f->update($d + ['reviewed_by' => auth()->id(), 'reviewed_at' => now()]);
        $this->audit->log('penilaian_temuan', $evidence, $before, $d + ['temuan' => $f->label]);

        return back()->with('success', 'Penilaian pemeriksa disimpan.');
    }

    public function assistant(Request $r, Evidence $evidence, Assistant $assistant)
    {
        Gate::authorize('staffView', $evidence);
        $d = $r->validate(['task' => ['required', Rule::in(array_keys(Assistant::TASKS))], 'query' => 'nullable|required_if:task,kata_kunci|string|max:100']);
        $this->audit->log('asisten_ai', $evidence, after: ['tugas' => $d['task']]);

        return response()->json($assistant->run($evidence, $d['task'], $d['query'] ?? null) + ['validated' => (bool) $evidence->transcription?->validated_at]);
    }

    private function findSegment(Evidence $e, int $id): TranscriptionSegment
    {
        return $e->transcription?->segments()->findOrFail($id) ?? abort(404);
    }

    private function owned(Evidence $e, AudioAnnotation $a): AudioAnnotation
    {
        abort_unless($a->evidence_id === $e->id && ! $a->withdrawn_at, 404);

        return $a;
    }
}
