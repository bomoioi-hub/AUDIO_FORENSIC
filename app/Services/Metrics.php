<?php

namespace App\Services;

/** Metrik evaluasi. Hanya dihitung terhadap kebenaran acuan yang dimasukkan pengguna. */
final class Metrics
{
    public static function normalize(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', mb_strtolower($s))));
    }

    public static function wer(string $ref, string $hyp): ?float
    {
        $r = array_values(array_filter(explode(' ', self::normalize($ref)), 'strlen'));

        return $r ? self::distance($r, array_values(array_filter(explode(' ', self::normalize($hyp)), 'strlen'))) / count($r) : null;
    }

    public static function cer(string $ref, string $hyp): ?float
    {
        $r = mb_str_split(self::normalize($ref));

        return $r ? self::distance($r, mb_str_split(self::normalize($hyp))) / count($r) : null;
    }

    private static function distance(array $a, array $b): int
    {
        $prev = range(0, count($b));
        foreach ($a as $i => $x) {
            $cur = [$i + 1];
            foreach ($b as $j => $y) {
                $cur[] = min($prev[$j + 1] + 1, $cur[$j] + 1, $prev[$j] + ($x === $y ? 0 : 1));
            }
            $prev = $cur;
        }

        return end($prev);
    }

    /**
     * Diarization Error Rate per frame 10 ms tanpa collar, dengan pemetaan label terbaik.
     *
     * @param  list<array{0: float, 1: float, 2: string}>  $ref
     * @param  list<array{0: float, 1: float, 2: string}>  $hyp
     */
    public static function der(array $ref, array $hyp): ?array
    {
        $grid = function (array $segs): array {
            $g = [];
            foreach ($segs as [$s, $e, $k]) {
                for ($t = (int) round($s * 100); $t < (int) round($e * 100); $t++) {
                    $g[$t][$k] = true;
                }
            }

            return $g;
        };
        $r = $grid($ref);
        $h = $grid($hyp);
        $total = array_sum(array_map('count', $r));
        if (! $total) {
            return null;
        }
        $co = [];
        foreach ($r as $t => $ks) {
            foreach ($ks as $k => $_) {
                foreach ($h[$t] ?? [] as $j => $_2) {
                    $co[$k][$j] = ($co[$k][$j] ?? 0) + 1;
                }
            }
        }
        $map = self::bestMap($co, array_keys($co));
        $miss = $fa = $conf = 0;
        foreach ($r + $h as $t => $_) {
            $a = array_keys($r[$t] ?? []);
            $b = array_keys($h[$t] ?? []);
            $ok = count(array_filter($a, fn ($k) => isset($map[$k]) && in_array($map[$k], $b, false)));
            $miss += max(0, count($a) - count($b));
            $fa += max(0, count($b) - count($a));
            $conf += min(count($a), count($b)) - $ok;
        }

        return ['der' => ($miss + $fa + $conf) / $total, 'missed' => $miss / $total, 'false_alarm' => $fa / $total, 'confusion' => $conf / $total];
    }

    private static function bestMap(array $co, array $keys, array $used = []): array
    {
        if (! $keys) {
            return [];
        }
        if (count($keys) > 7) { // pencarian penuh terlalu mahal; ambil pasangan terbesar lebih dahulu
            $pairs = [];
            foreach ($co as $k => $js) {
                foreach ($js as $j => $n) {
                    $pairs[] = [$n, $k, $j];
                }
            }
            rsort($pairs);
            $m = [];
            foreach ($pairs as [, $k, $j]) {
                if (! isset($m[$k]) && ! in_array($j, $m, true)) {
                    $m[$k] = $j;
                }
            }

            return $m;
        }
        $k = array_shift($keys);
        $value = fn (array $m) => array_sum(array_map(fn ($a, $b) => $co[$a][$b] ?? 0, array_keys($m), $m));
        $best = self::bestMap($co, $keys, $used);
        foreach ($co[$k] as $j => $_) {
            if (! in_array($j, $used, true)) {
                $m = [$k => $j] + self::bestMap($co, $keys, [...$used, $j]);
                $best = $value($m) > $value($best) ? $m : $best;
            }
        }

        return $best;
    }

    /** @param list<array{0: bool, 1: bool}> $rows pasangan [acuan, prediksi]; true berarti dimanipulasi */
    public static function classification(array $rows): ?array
    {
        if (! $rows) {
            return null;
        }
        $c = ['tp' => 0, 'fp' => 0, 'tn' => 0, 'fn' => 0];
        foreach ($rows as [$y, $p]) {
            $c[$y ? ($p ? 'tp' : 'fn') : ($p ? 'fp' : 'tn')]++;
        }
        $d = fn ($a, $b) => $b ? $a / $b : null; // penyebut nol berarti metrik tidak terdefinisi, bukan nol
        $pr = $d($c['tp'], $c['tp'] + $c['fp']);
        $re = $d($c['tp'], $c['tp'] + $c['fn']);

        return ['accuracy' => ($c['tp'] + $c['tn']) / count($rows), 'precision' => $pr, 'recall' => $re, 'f1' => $pr !== null && $re !== null && $pr + $re > 0 ? 2 * $pr * $re / ($pr + $re) : null,
            'false_positive_rate' => $d($c['fp'], $c['fp'] + $c['tn']), 'false_negative_rate' => $d($c['fn'], $c['fn'] + $c['tp']), 'samples' => count($rows)] + $c;
    }
}
