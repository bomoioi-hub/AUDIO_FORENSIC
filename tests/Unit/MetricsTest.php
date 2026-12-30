<?php

namespace Tests\Unit;

use App\Services\Metrics;
use App\Services\SpeakerAssigner;
use App\Support\Format;
use PHPUnit\Framework\TestCase;

class MetricsTest extends TestCase
{
    public function test_word_and_character_error_rate(): void
    {
        $this->assertSame(0.0, (float) Metrics::wer('Rapat hari Kamis.', 'rapat hari kamis'));
        $this->assertEqualsWithDelta(1 / 4, Metrics::wer('kita rapat hari kamis', 'kita rapat hari rabu'), 1e-9);
        $this->assertEqualsWithDelta(2 / 4, Metrics::wer('kita rapat hari kamis', 'kita kamis'), 1e-9);
        $this->assertGreaterThan(1, Metrics::wer('ya', 'tidak tahu sama sekali'));
        $this->assertEqualsWithDelta(1 / 4, Metrics::cer('kamu', 'kami'), 1e-9);
        $this->assertNull(Metrics::wer('', 'apa saja')); // tanpa acuan tidak ada angka
    }

    public function test_diarization_error_rate(): void
    {
        $ref = [[0, 5, 'A'], [5, 10, 'B']];
        $this->assertEqualsWithDelta(0, Metrics::der($ref, [[0, 5, 'x'], [5, 10, 'y']])['der'], 1e-9); // nama label tidak berpengaruh
        $this->assertEqualsWithDelta(.5, Metrics::der($ref, [[0, 10, 'x']])['confusion'], 1e-9);
        $this->assertEqualsWithDelta(.2, Metrics::der($ref, [[0, 5, 'x'], [5, 8, 'y']])['missed'], 1e-9);
        $this->assertEqualsWithDelta(.2, Metrics::der($ref, [[0, 5, 'x'], [5, 12, 'y']])['false_alarm'], 1e-9);
        $this->assertNull(Metrics::der([], [[0, 1, 'x']]));
    }

    public function test_classification_metrics_are_undefined_rather_than_zero(): void
    {
        $m = Metrics::classification([[true, true], [true, false], [false, false], [false, true], [false, false]]);
        $this->assertEqualsWithDelta(.6, $m['accuracy'], 1e-9);
        $this->assertEqualsWithDelta(.5, $m['precision'], 1e-9);
        $this->assertEqualsWithDelta(.5, $m['f1'], 1e-9);
        $this->assertEqualsWithDelta(1 / 3, $m['false_positive_rate'], 1e-9);
        $this->assertNull(Metrics::classification([[false, false]])['precision']);
    }

    public function test_time_format(): void
    {
        $this->assertSame('00:00:01.500', Format::time(1.5));
        $this->assertSame('01:01:01.001', Format::time(3661.001));
        $this->assertSame('00:01:00.000', Format::time(59.9999));
    }

    public function test_words_are_grouped_by_speaker(): void
    {
        $w = fn ($i, $s) => ['id' => $i, 'start' => $i, 'end' => $i + 1, 'word' => " k$i", 'speaker' => $s];
        $this->assertCount(1, SpeakerAssigner::groups([$w(0, 1), $w(1, 1), $w(2, 2), $w(3, 1), $w(4, 1)]));
        $this->assertCount(2, SpeakerAssigner::groups([$w(0, 1), $w(1, 1), $w(2, 2), $w(3, 2), $w(4, 2)]));
    }
}
