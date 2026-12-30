<?php

namespace App\Services;

use App\Models\Evidence;
use App\Models\TranscriptionSegment;
use Illuminate\Support\Collection;

/** Mencocokkan transkripsi dengan hasil diarization, sampai tingkat kata bila timestamp kata tersedia. */
class SpeakerAssigner
{
    public function assign(Evidence $e): void
    {
        $t = $e->transcription;
        $turns = $e->speakers()->with('segments')->get()->flatMap(fn ($s) => $s->segments->map(fn ($g) => [$g->start_time, $g->end_time, $s->id]))->sortBy(0)->values();
        if (! $t || $turns->isEmpty()) {
            return;
        }
        foreach ($t->segments()->where('kind', '!=', 'no_speech')->with('words')->get() as $seg) {
            if ($seg->is_edited || $seg->words->isEmpty()) {
                $seg->update(['speaker_id' => $this->speakerAt($turns, $seg->start_time, $seg->end_time)]);

                continue;
            }
            $this->split($seg, self::groups($seg->words->map(fn ($w) => ['id' => $w->id, 'start' => $w->start_time, 'end' => $w->end_time, 'word' => $w->word, 'speaker' => $this->speakerAt($turns, $w->start_time, $w->end_time)])->all()));
        }
    }

    /** Kelompok kata berurutan dengan pembicara sama. Satu kata terselip dianggap galat batas dan ikut tetangganya. */
    public static function groups(array $words): array
    {
        $groups = [];
        foreach ($words as $w) {
            $w['speaker'] ??= $groups ? end($groups)['speaker'] : null;
            if ($groups && end($groups)['speaker'] === $w['speaker']) {
                $groups[array_key_last($groups)]['words'][] = $w;
            } else {
                $groups[] = ['speaker' => $w['speaker'], 'words' => [$w]];
            }
        }
        $out = [];
        foreach ($groups as $i => $g) {
            $prev = $out ? end($out) : null;
            if ($prev && ($prev['speaker'] === $g['speaker'] || count($g['words']) < 2 && count($groups) > 1)) {
                array_push($out[array_key_last($out)]['words'], ...$g['words']);
            } elseif (! $prev && count($g['words']) < 2 && isset($groups[$i + 1])) {
                $out[] = ['speaker' => $groups[$i + 1]['speaker'], 'words' => $g['words']];
            } else {
                $out[] = $g;
            }
        }

        return $out;
    }

    private function split(TranscriptionSegment $seg, array $groups): void
    {
        if (count($groups) === 1) {
            $seg->update(['speaker_id' => $groups[0]['speaker']]);

            return;
        }
        $end = $seg->end_time;
        foreach ($groups as $i => $g) {
            $text = trim(implode('', array_column($g['words'], 'word')));
            $data = ['speaker_id' => $g['speaker'], 'start_time' => $i ? $g['words'][0]['start'] : $seg->start_time, 'end_time' => $i === count($groups) - 1 ? $end : end($g['words'])['end'],
                'raw_text' => $text, 'text' => $seg->kind === 'speech' ? $text : $seg->text];
            if ($i === 0) {
                $seg->update($data);
            } else {
                $new = $seg->transcription->segments()->create($data + $seg->only(['kind', 'avg_logprob', 'no_speech_prob']));
                $seg->words()->whereIn('id', array_column($g['words'], 'id'))->update(['segment_id' => $new->id]);
            }
        }
    }

    private function speakerAt(Collection $turns, float $a, float $b): ?int
    {
        $score = [];
        $near = [0.5, null];
        foreach ($turns as [$s, $e, $id]) {
            $o = min($b, $e) - max($a, $s);
            if ($o > 0) {
                $score[$id] = ($score[$id] ?? 0) + $o;
            } elseif (-$o < $near[0]) {
                $near = [-$o, $id];
            }
        }
        arsort($score);

        return array_key_first($score) ?? $near[1];
    }
}
