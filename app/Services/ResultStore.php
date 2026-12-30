<?php

namespace App\Services;

use App\Models\AnalysisJob;
use App\Models\AnalysisResult;
use App\Models\Evidence;
use App\Models\ManipulationFinding;
use App\Models\Speaker;
use App\Models\Transcription;
use App\Support\Format;
use App\Support\Labels;
use Illuminate\Support\Facades\DB;

/** Menyimpan hasil Python. Hasil lama tidak dihapus, hanya ditandai bukan yang terkini. */
class ResultStore
{
    private const COLORS = ['#1f8a8a', '#c9772b', '#6a5acd', '#b83b5e', '#4c8c2b', '#2b6cb0', '#8d6e63', '#a0782c'];

    public function __construct(private EvidenceVault $vault, private Custody $custody, private SpeakerAssigner $assigner) {}

    public function save(AnalysisJob $job, string $unit, array $r): void
    {
        DB::transaction(fn () => match ($unit) {
            'speech' => $this->derived($job, 'speech', 'Audio kerja mono 16 kHz', $r['output'], 'Konversi FFmpeg', $r['parameters'], $r['versions']),
            'transcribe' => $this->transcription($job, $r),
            'diarize' => $this->diarization($job, $r),
            'analyze' => $this->analysis($job, $r),
            'render' => $this->render($job, $r),
            'enhance' => $this->enhanced($job, $r),
            'segment' => $this->segment($job, $r),
        });
    }

    public function metadata(AnalysisJob $job, array $m): void
    {
        DB::transaction(function () use ($job, $m) {
            $cut = fn ($v, $n = 250) => $v === null ? null : mb_substr((string) $v, 0, $n);
            $job->evidence->metadata()->updateOrCreate(['evidence_id' => $job->evidence_id], [
                'container' => $cut($m['container'], 80), 'codec' => $cut($m['codec'], 40), 'sample_rate' => $m['sample_rate'], 'channels' => $m['channels'], 'bit_rate' => $m['bit_rate'], 'bit_depth' => $m['bit_depth'],
                'duration' => $m['duration'], 'encoder' => $cut($m['encoder'] ?? $m['encoder_marker']), 'creation_time' => $cut($m['creation_time'], 100), 'modification_time' => $cut($m['modification_time'], 100),
                'device' => $m['device'], 'application' => $m['application'], 'tags' => $m['tags'], 'raw' => $m['raw'],
            ]);
            $this->result($job, 'metadata', $m, 'Pembacaan struktur kontainer dan tag dengan FFprobe', 'Metadata dapat berubah atau dimanipulasi, termasuk oleh aplikasi pesan, dan tidak otomatis membuktikan keaslian rekaman.');
        });
    }

    private function transcription(AnalysisJob $job, array $r): void
    {
        $e = $job->evidence;
        $e->hasMany(Transcription::class)->update(['is_current' => false]);
        $t = Transcription::create(['evidence_id' => $e->id, 'analysis_job_id' => $job->id, 'engine' => $r['engine'], 'model' => $r['model'], 'device' => $r['device'], 'language' => $r['language'],
            'language_probability' => $r['language_probability'], 'processing_seconds' => $r['processing_seconds'], 'real_time_factor' => $r['real_time_factor'], 'parameters' => $r['parameters'], 'raw_result' => $r]);
        foreach ($r['segments'] as $s) {
            $seg = $t->segments()->create(['start_time' => $s['start'], 'end_time' => max($s['start'], $s['end']), 'kind' => $s['flag'] ?? 'speech', 'text' => $s['flag'] ? Labels::UNCLEAR : $s['text'], 'raw_text' => $s['text'],
                'avg_logprob' => $s['avg_logprob'], 'no_speech_prob' => $s['no_speech_prob']]);
            $seg->words()->insert(array_map(fn ($w) => ['segment_id' => $seg->id, 'start_time' => $w['start'], 'end_time' => $w['end'], 'word' => mb_substr($w['word'], 0, 150), 'probability' => $w['probability']], $s['words']));
        }
        foreach ($r['non_speech'] as $g) {
            $t->segments()->create(['start_time' => $g['start'], 'end_time' => $g['end'], 'kind' => 'no_speech', 'text' => Labels::NO_SPEECH]);
        }
        $this->parameters($job, 'transkripsi', $r['parameters'] + ['model' => $r['model'], 'device' => $r['device']], $r['versions']);
        $this->assigner->assign($e->fresh());
    }

    private function diarization(AnalysisJob $job, array $r): void
    {
        $e = $job->evidence;
        $e->hasMany(Speaker::class)->update(['is_current' => false]);
        $map = [];
        foreach ($r['speakers'] as $s) {
            $map[$s['speaker']] = $e->speakers()->create(['analysis_job_id' => $job->id, 'number' => $s['speaker'], 'original_label' => 'Speaker '.$s['speaker'], 'label' => 'Speaker '.$s['speaker'], 'color' => self::COLORS[($s['speaker'] - 1) % count(self::COLORS)]]);
        }
        foreach ($r['segments'] as $s) {
            $over = collect($r['overlaps'])->contains(fn ($o) => in_array($s['speaker'], $o['speakers'], true) && $o['start'] < $s['end'] && $s['start'] < $o['end']);
            $map[$s['speaker']]->segments()->create(['start_time' => $s['start'], 'end_time' => $s['end'], 'is_overlap' => $over]);
        }
        $this->result($job, 'diarization', collect($r)->except('versions')->all(), 'Mesin '.$r['engine'], $r['limitations'].' '.implode(' ', $r['notes']));
        $this->parameters($job, 'diarization', $r['parameters'] + ['engine' => $r['engine']], $r['versions']);
        $this->assigner->assign($e->fresh());
    }

    private function analysis(AnalysisJob $job, array $r): void
    {
        $v = $r['versions'];
        $this->image($job, 'waveform', 'Bentuk gelombang', $r['waveform']['file'], [], $v);
        $this->spectrogramImages($job, $r['spectrogram'], $v);
        $this->result($job, 'waveform', $r['waveform'], 'Selubung minimum, maksimum, dan RMS dari seluruh sampel', 'Gambar adalah ringkasan. Detail di bawah lebar satu titik tidak terlihat tanpa pembesaran.');
        $this->result($job, 'spectrogram', $r['spectrogram'], 'STFT dengan jendela Hann dan mel spectrogram', 'Resolusi waktu dan frekuensi saling membatasi. Rekaman panjang diringkas menjadi rata-rata beberapa frame per kolom.');
        foreach (['noise', 'clipping', 'silence', 'continuity'] as $m) {
            $this->result($job, $m, $r[$m], $r[$m]['method'], $r[$m]['limitations']);
            $this->parameters($job, $m, $r[$m]['parameters'], $v);
        }
        $res = $this->result($job, 'manipulation', $r['manipulation'], 'Gabungan metode yang dirinci pada setiap indikasi', $r['manipulation']['disclaimer']);
        ManipulationFinding::where('evidence_id', $job->evidence_id)->update(['is_current' => false]);
        foreach ($r['manipulation']['findings'] as $f) {
            ManipulationFinding::create(['evidence_id' => $job->evidence_id, 'analysis_result_id' => $res->id, 'type' => $f['type'], 'label' => $f['label'], 'start_time' => $f['start'], 'end_time' => $f['end'], 'category' => $f['category'],
                'method' => $f['method'], 'parameters' => $f['parameters'], 'evidence' => $f['evidence'], 'limitations' => $f['limitations']]);
        }
    }

    private function render(AnalysisJob $job, array $r): void
    {
        $s = $r['spectrogram'];
        $label = ' '.Format::time($s['start']).' sampai '.Format::time($s['end']);
        $a = $this->image($job, 'spectrogram_region', 'Spektrogram'.$label, $s['files']['spectrogram'], $s['parameters']);
        $b = $this->image($job, 'mel_region', 'Mel spectrogram'.$label, $s['files']['mel'], $s['parameters']);
        $this->result($job, 'spectrogram_region', $s + ['derivatives' => ['spectrogram' => $a->uuid, 'mel' => $b->uuid]], 'STFT rentang terpilih', '');
    }

    private function enhanced(AnalysisJob $job, array $r): void
    {
        $names = ['noise_reduction' => 'Noise reduction', 'high_pass' => 'High pass', 'low_pass' => 'Low pass', 'band_pass' => 'Band pass', 'normalize' => 'Normalisasi', 'volume' => 'Volume', 'equalizer' => 'Equalizer', 'hum_removal' => 'Hum removal', 'voice_enhancement' => 'Voice enhancement'];
        $method = implode(', ', array_map(fn ($f) => $names[$f['type']], $r['filters']));
        $this->derived($job, 'enhanced', 'DERIVED AUDIO: '.$method, $r['output'], $method, ['filters' => $r['filters'], 'clipped_samples' => $r['clipped_samples']], $r['versions'], true);
        $this->parameters($job, 'enhancement', ['filters' => $r['filters']], $r['versions']);
    }

    private function segment(AnalysisJob $job, array $r): void
    {
        $p = $r['parameters'];
        $this->derived($job, 'segment', 'DERIVED AUDIO: segmen '.Format::time($p['start']).' sampai '.Format::time($p['end']), $r['output'], 'Pemotongan FFmpeg', $p, $r['versions'], true);
    }

    private function derived(AnalysisJob $job, string $type, string $label, array $out, string $method, array $params, array $versions, bool $custody = false): void
    {
        $e = $job->evidence;
        $d = $this->vault->derive($e, $type, mb_substr($label, 0, 200), "work/{$e->uuid}/{$out['file']}", ['duration' => $out['duration'], 'method' => mb_substr($method, 0, 200), 'parameters' => $params, 'versions' => $versions, 'created_by' => $job->requested_by]);
        if ($custody) {
            $this->custody->record($e->case, $e, 'turunan', ['user_id' => $job->requested_by, 'actor_name' => $job->requester?->name ?? 'Sistem', 'purpose' => $d->label, 'hash_after' => $d->sha256, 'notes' => 'Berkas turunan. Barang bukti asli tidak diubah.']);
        }
    }

    private function spectrogramImages(AnalysisJob $job, array $s, array $versions): void
    {
        $this->image($job, 'spectrogram', 'Spektrogram STFT', $s['files']['spectrogram'], $s['parameters'], $versions);
        $this->image($job, 'mel', 'Mel spectrogram', $s['files']['mel'], $s['parameters'], $versions);
    }

    private function image(AnalysisJob $job, string $type, string $label, string $file, array $params = [], array $versions = [])
    {
        return $this->vault->derive($job->evidence, $type, $label, "work/{$job->evidence->uuid}/$file", ['parameters' => $params, 'versions' => $versions, 'method' => 'Matplotlib', 'created_by' => $job->requested_by]);
    }

    private function result(AnalysisJob $job, string $module, array $data, string $method, string $limits): AnalysisResult
    {
        AnalysisResult::where(['evidence_id' => $job->evidence_id, 'module' => $module])->update(['is_current' => false]);

        return AnalysisResult::create(['evidence_id' => $job->evidence_id, 'analysis_job_id' => $job->id, 'module' => $module, 'method' => $method, 'limitations' => trim($limits), 'data' => $data]);
    }

    private function parameters(AnalysisJob $job, string $module, array $params, array $versions): void
    {
        $job->parameters()->create(compact('module') + ['parameters' => $params, 'versions' => $versions]);
    }
}
