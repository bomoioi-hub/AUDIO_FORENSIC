<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf as DomPdf;
use setasign\Fpdi\Fpdi;

/** Merender bagian potret dan lanskap secara terpisah, lalu menggabungkannya dengan kepala, kaki, dan nomor halaman seragam. */
class Pdf
{
    /**
     * @param  list<array{html: string, landscape?: bool}>  $parts
     * @param  array{header?: string, footer?: string, watermark?: ?string, cover?: bool, title?: string}  $o
     */
    public function render(array $parts, array $o = []): string
    {
        $dir = storage_path('app/private/tmp');
        is_dir($dir) || mkdir($dir, 0770, true);
        $files = [];
        try {
            foreach ($parts as $p) {
                $files[] = $f = tempnam($dir, 'pdf');
                file_put_contents($f, DomPdf::setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isFontSubsettingEnabled' => true, 'defaultFont' => 'DejaVu Sans', 'dpi' => 110, 'chroot' => [storage_path('app/private'), public_path()]])
                    ->loadHTML($p['html'])->setPaper('a4', ($p['landscape'] ?? false) ? 'landscape' : 'portrait')->output());
            }

            return $this->merge($files, $o);
        } finally {
            array_map('unlink', $files);
        }
    }

    private function merge(array $files, array $o): string
    {
        $pdf = new class extends Fpdi
        {
            public function rotatedText(float $x, float $y, string $t, float $deg): void
            {
                $a = deg2rad($deg);
                [$c, $s, $k] = [cos($a), sin($a), $this->k];
                $this->_out(sprintf('q %.5F %.5F %.5F %.5F %.2F %.2F cm 1 0 0 1 %.2F %.2F cm', $c, $s, -$s, $c, $x * $k, ($this->h - $y) * $k, -$x * $k, -($this->h - $y) * $k));
                $this->Text($x, $y, $t);
                $this->_out('Q');
            }
        };
        $pdf->SetAutoPageBreak(false);
        $pdf->SetTitle($o['title'] ?? 'Audio Forensic AI', true);
        $pdf->SetCreator('Audio Forensic AI '.config('afai.version'));
        $pdf->AliasNbPages('{total}');
        $enc = fn (string $s) => mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        $page = 0;
        foreach ($files as $f) {
            $n = $pdf->setSourceFile($f);
            for ($i = 1; $i <= $n; $i++) {
                $tpl = $pdf->importPage($i);
                $size = $pdf->getTemplateSize($tpl);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($tpl);
                $page++;
                [$w, $h] = [$size['width'], $size['height']];
                if ($o['watermark'] ?? null) {
                    $pdf->SetFont('Helvetica', 'B', 68);
                    $pdf->SetTextColor(236, 236, 236);
                    $pdf->rotatedText($w / 2 - 45, $h / 2 + 35, $enc($o['watermark']), 45);
                }
                if ($page === 1 && ($o['cover'] ?? false)) {
                    continue;
                }
                $pdf->SetFont('Helvetica', '', 7.5);
                $pdf->SetTextColor(95, 105, 115);
                $pdf->SetDrawColor(200, 206, 212);
                $pdf->Line(18, $h - 14, $w - 18, $h - 14);
                $pdf->SetXY(18, $h - 13);
                $pdf->Cell($w - 66, 5, $enc(mb_strimwidth($o['footer'] ?? '', 0, 130, '...')), 0, 0, 'L');
                $pdf->SetXY($w - 48, $h - 13);
                $pdf->Cell(34, 5, $enc("Halaman $page dari {total}"), 0, 0, 'R');
                if ($o['header'] ?? null) {
                    $pdf->SetXY(18, 8);
                    $pdf->Cell($w - 36, 5, $enc(mb_strimwidth($o['header'], 0, 150, '...')), 0, 0, 'L');
                }
            }
        }

        return $pdf->Output('S');
    }
}
