<?php

namespace App\Services;

use App\Models\Evidence;
use App\Models\TranscriptionSegment;
use App\Support\Format;
use App\Support\Labels;
use Illuminate\Support\Collection;

/**
 * Asisten ekstraktif yang berjalan lokal. Ia hanya memilih, mengurutkan, dan mengelompokkan kalimat yang sudah ada
 * di transkripsi, sehingga tidak dapat mengarang isi percakapan. Setiap butir membawa rujukan segmen.
 */
class Assistant
{
    public const TASKS = ['ringkasan' => 'Ringkasan percakapan', 'kronologi' => 'Kronologi', 'topik' => 'Kelompok topik', 'pembicara' => 'Per pembicara', 'kata_kunci' => 'Cari kata kunci', 'teknis' => 'Ringkasan temuan teknis', 'draf' => 'Draf bahan laporan'];

    private const STOP = 'yang dan di ke dari untuk pada dengan ini itu adalah akan sudah telah tidak ya saya kami kita anda dia mereka ada atau juga karena jadi kalau bisa apa apakah nanti lagi saja sih kok dong nya oleh sebagai dalam lebih sangat masih seperti maka bila agar baik oke halo iya bukan belum hanya para bagi tentang tersebut kamu aku the a an of to in is it and that for on you we are was be this with as at i my your so but not have do';

    /** @return array{task: string, title: string, items: list<array>, note: ?string} */
    public function run(Evidence $e, string $task, ?string $query = null): array
    {
        $segs = $this->segments($e);
        $needsText = ! in_array($task, ['teknis', 'draf'], true);
        if ($needsText && $segs->isEmpty()) {
            return ['task' => $task, 'title' => self::TASKS[$task], 'items' => [], 'note' => 'Belum ada transkripsi yang dapat dirujuk.'];
        }
        $items = match ($task) {
            'ringkasan' => $this->summary($segs),
            'kronologi' => $this->chronology($segs),
            'topik' => $this->topics($segs),
            'pembicara' => $this->speakers($e, $segs),
            'kata_kunci' => $this->search($segs, (string) $query),
            'teknis' => $this->technical($e),
            'draf' => [...$this->technical($e), ...array_map(fn ($i) => ['heading' => 'Bagian percakapan yang menonjol'] + $i, $segs->isEmpty() ? [] : $this->summary($segs, 5))],
        };

        return ['task' => $task, 'title' => self::TASKS[$task], 'items' => $items, 'note' => $items ? null : 'Tidak ada bagian yang cocok.'];
    }

    private function segments(Evidence $e): Collection
    {
        return $e->transcription ? $e->transcription->segments()->where('kind', 'speech')->with('speaker')->get() : collect();
    }

    private function ref(TranscriptionSegment $s): array
    {
        return ['segment_id' => $s->id, 'start' => $s->start_time, 'time' => Format::time($s->start_time), 'speaker' => $s->speaker?->label];
    }

    /** @return list<string> */
    private function terms(string $text): array
    {
        static $stop;
        $stop ??= array_flip(explode(' ', self::STOP));

        return array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY), fn ($w) => mb_strlen($w) > 2 && ! isset($stop[$w])));
    }

    /** Bobot TF-IDF rata-rata tiap segmen; kalimat dengan istilah khas memperoleh skor lebih tinggi. */
    private function scores(Collection $segs): array
    {
        $docs = $segs->mapWithKeys(fn ($s) => [$s->id => $this->terms($s->text)]);
        $df = array_count_values($docs->flatMap(fn ($t) => array_unique($t))->all());
        $tf = array_count_values($docs->flatten()->all());
        $n = $docs->count();

        return $docs->map(fn ($t) => count($t) < 2 ? 0 : array_sum(array_map(fn ($w) => log(1 + $tf[$w]) * log(1 + $n / $df[$w]), array_unique($t))) / sqrt(count($t) + 3))->all();
    }

    private function summary(Collection $segs, ?int $n = null): array
    {
        $score = $this->scores($segs);
        $n ??= max(3, min(12, (int) ceil($segs->count() * 0.2)));

        return $segs->filter(fn ($s) => $score[$s->id] > 0)->sortByDesc(fn ($s) => $score[$s->id])->take($n)->sortBy('start_time')->map(fn ($s) => ['text' => $s->text, 'refs' => [$this->ref($s)]])->values()->all();
    }

    private function chronology(Collection $segs): array
    {
        $blocks = [];
        foreach ($segs as $s) {
            $last = array_key_last($blocks);
            if ($last !== null && $s->start_time - end($blocks[$last])->end_time < 3 && count($blocks[$last]) < 8) {
                $blocks[$last][] = $s;
            } else {
                $blocks[] = [$s];
            }
        }
        $score = $this->scores($segs);

        return array_map(function ($b) use ($score) {
            $top = collect($b)->sortByDesc(fn ($s) => $score[$s->id])->first();
            $who = collect($b)->map(fn ($s) => $s->speaker?->label)->filter()->unique()->implode(', ');

            return ['heading' => Format::time($b[0]->start_time).' sampai '.Format::time(end($b)->end_time).($who ? " ($who)" : ''), 'text' => $top->text, 'refs' => [$this->ref($top)]];
        }, $blocks);
    }

    private function topics(Collection $segs): array
    {
        $count = array_count_values($segs->flatMap(fn ($s) => array_unique($this->terms($s->text)))->all());
        arsort($count);
        $used = [];
        $out = [];
        foreach (array_slice(array_filter($count, fn ($c) => $c > 1), 0, 20, true) as $term => $c) {
            $hits = $segs->filter(fn ($s) => in_array((string) $term, $this->terms($s->text), true));
            if ($hits->pluck('id')->diff($used)->isEmpty()) {
                continue;
            }
            $used = [...$used, ...$hits->pluck('id')];
            $out[] = ['heading' => "Istilah \"$term\", muncul pada $c segmen", 'text' => $hits->first()->text, 'refs' => $hits->map(fn ($s) => $this->ref($s))->values()->all()];
            if (count($out) === 8) {
                break;
            }
        }

        return $out;
    }

    private function speakers(Evidence $e, Collection $segs): array
    {
        return $segs->groupBy(fn ($s) => $s->speaker?->label ?? 'Tanpa label')->map(function ($g, $label) {
            $dur = $g->sum(fn ($s) => $s->end_time - $s->start_time);

            return ['heading' => "$label, {$g->count()} segmen, ".Format::number($dur, 1).' detik', 'text' => $g->pluck('text')->implode(' '), 'refs' => $g->map(fn ($s) => $this->ref($s))->values()->all()];
        })->values()->all();
    }

    private function search(Collection $segs, string $q): array
    {
        $q = trim($q);

        return $q === '' ? [] : $segs->filter(fn ($s) => mb_stripos($s->text, $q) !== false)->map(fn ($s) => ['text' => $s->text, 'refs' => [$this->ref($s)]])->values()->all();
    }

    private function technical(Evidence $e): array
    {
        $out = [];
        $at = fn ($f) => $f->start_time === null ? [] : [['segment_id' => null, 'start' => $f->start_time, 'time' => Format::time($f->start_time), 'speaker' => null]];
        if ($n = $e->result('noise')?->data) {
            $out[] = ['heading' => 'Noise', 'text' => 'Perkiraan noise floor '.Format::number($n['noise_floor_db'], 1).' dBFS dan SNR '.Format::number($n['snr_db'], 1).' dB.', 'refs' => []];
        }
        if ($c = $e->result('clipping')?->data) {
            $out[] = ['heading' => 'Clipping', 'text' => $c['affected_samples'].' sampel terdampak ('.Format::number($c['percentage'], 4).' persen) pada '.$c['region_count'].' bagian.', 'refs' => []];
        }
        if ($s = $e->result('silence')?->data) {
            $out[] = ['heading' => 'Hening', 'text' => $s['count'].' bagian hening dengan total '.Format::number($s['total_duration'], 1).' detik.', 'refs' => []];
        }
        foreach ($e->findings()->where('category', '!=', 'none')->orderBy('start_time')->get() as $f) {
            $out[] = ['heading' => $f->label, 'text' => Labels::get('FINDING_CATEGORY', $f->category).'. Keterbatasan: '.$f->limitations, 'refs' => $at($f)];
        }

        return $out;
    }
}
