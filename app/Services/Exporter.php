<?php

namespace App\Services;

use App\Exceptions\ActionError;
use App\Models\Evidence;
use App\Models\InstitutionSetting;
use App\Models\Report;
use App\Support\Format;
use App\Support\Labels;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings as WordSettings;

class Exporter
{
    /** format => [ekstensi, tipe konten, label] */
    public const FORMATS = [
        'transkripsi-pdf' => ['pdf', 'application/pdf', 'PDF transkripsi'], 'transkripsi-docx' => ['docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'DOCX transkripsi'],
        'transkripsi-xlsx' => ['xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'XLSX transkripsi'], 'transkripsi-csv' => ['csv', 'text/csv; charset=UTF-8', 'CSV transkripsi'], 'transkripsi-txt' => ['txt', 'text/plain; charset=UTF-8', 'TXT transkripsi'],
        'transkripsi-srt' => ['srt', 'application/x-subrip', 'SRT subtitle'], 'transkripsi-vtt' => ['vtt', 'text/vtt', 'VTT subtitle'], 'metadata-pdf' => ['pdf', 'application/pdf', 'PDF metadata'], 'custody-pdf' => ['pdf', 'application/pdf', 'PDF chain of custody'],
        'analisis-json' => ['json', 'application/json', 'JSON hasil analisis'], 'clipping-csv' => ['csv', 'text/csv; charset=UTF-8', 'CSV clipping'],
    ];

    public function __construct(private Pdf $pdf, private ReportService $reports) {}

    /** @return array{string, string, string} isi, tipe konten, nama berkas */
    public function make(Evidence $e, string $format): array
    {
        [$ext, $mime] = self::FORMATS[$format] ?? throw new ActionError('Format ekspor tidak dikenal.');
        $segs = str_starts_with($format, 'transkripsi') ? ($e->transcription?->segments()->with('speaker')->get() ?? throw new ActionError('Transkripsi belum tersedia.')) : collect();
        $body = match ($format) {
            'transkripsi-pdf' => $this->pdfOf('pdf.transcript', $e, 'Transkripsi', compact('segs')),
            'transkripsi-docx' => $this->docx($e, $segs),
            'transkripsi-xlsx' => $this->xlsx($e, $segs),
            'transkripsi-csv' => $this->csv(['No', 'Mulai', 'Selesai', 'Pembicara', 'Percakapan', 'Jenis'], $segs->values()->map(fn ($s, $i) => [...$this->row($s, $i), Labels::get('SEGMENT_KIND', $s->kind)])),
            'transkripsi-txt' => $this->txt($e, $segs),
            'transkripsi-srt' => $this->spoken($segs)->map(fn ($s, $i) => ($i + 1)."\n".Format::time($s->start_time, ',').' --> '.Format::time($s->end_time, ',')."\n".$this->line($s)."\n")->implode("\n"),
            'transkripsi-vtt' => "WEBVTT\n\n".$this->spoken($segs)->map(fn ($s) => Format::time($s->start_time).' --> '.Format::time($s->end_time)."\n".str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $this->line($s))."\n")->implode("\n"),
            'metadata-pdf' => $this->pdfOf('pdf.metadata', $e, 'Metadata'),
            'custody-pdf' => $this->pdfOf('pdf.custody', $e, 'Chain of Custody', landscape: true),
            'analisis-json' => json_encode($this->json($e), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION),
            'clipping-csv' => $this->csv(['Mulai', 'Selesai', 'Jumlah sampel', 'Kejadian', 'Kanal'], collect(($e->result('clipping') ?? throw new ActionError('Analisis clipping belum tersedia.'))->data['regions'])->map(fn ($r) => [Format::time($r['start']), Format::time($r['end']), $r['samples'], $r['events'], implode(' ', $r['channels'])])),
        };

        return [$body, $mime, "{$e->evidence_number}-".str_replace("-$ext", '', $format).".$ext"];
    }

    /** DOCX draf laporan dengan isi yang sama seperti bagian naratif PDF. */
    public function reportDocx(Report $r): string
    {
        $w = $this->word();
        $s = $w->addSection();
        $s->addTitle('LAPORAN PEMERIKSAAN FORENSIK AUDIO DIGITAL', 1);
        $s->addText(($r->status === 'terbit' ? 'Salinan kerja, bukan dokumen resmi. ' : 'DRAF. ')."Nomor laporan {$r->report_number}, nomor kasus {$r->case->case_number}, versi {$r->version}.", ['italic' => true]);
        $s->addText("Pemohon: {$r->case->applicant->full_name}, {$r->case->applicant->institution_name}.");
        $chapter = null;
        $names = ['BAB I' => 'PENDAHULUAN', 'BAB II' => 'BARANG BUKTI', 'BAB III' => 'METODOLOGI', 'BAB IV' => 'HASIL PEMERIKSAAN', 'BAB V' => 'ANALISIS DAN PEMBAHASAN', 'BAB VI' => 'KESIMPULAN', 'BAB VII' => 'PENUTUP'];
        foreach (ReportService::SECTIONS as $k => [$bab, $title]) {
            if ($bab !== $chapter) {
                $s->addTitle("$bab {$names[$bab]}", 2);
                $chapter = $bab;
                if ($bab === 'BAB II') {
                    foreach ($r->case->evidences as $e) {
                        $s->addText("{$e->evidence_number}: {$e->file->original_name}, ".strtoupper($e->file->extension).', '.Format::bytes($e->file->size).', durasi '.Format::time($e->file->duration).". SHA-256 {$e->file->sha256}");
                    }
                }
                if ($bab === 'BAB IV') {
                    foreach ($r->case->evidences as $e) {
                        foreach (app(Assistant::class)->run($e, 'teknis')['items'] as $i) {
                            $s->addText("{$e->evidence_number}, {$i['heading']}".($i['refs'] ? ' pada '.$i['refs'][0]['time'] : '').": {$i['text']}");
                        }
                    }
                }
            }
            $s->addTitle($title, 3);
            foreach (preg_split('/\R{2,}/', trim($r->content[$k] ?? '')) as $p) {
                $s->addText($p !== '' ? preg_replace('/\s*\R\s*/', ' ', $p) : '(belum diisi)', null, ['alignment' => 'both']);
            }
        }

        return $this->save($w);
    }

    private function row($s, int $i): array
    {
        return [$i + 1, Format::time($s->start_time), Format::time($s->end_time), $s->speaker?->label ?? '-', $s->text];
    }

    private function line($s): string
    {
        return ($s->speaker ? $s->speaker->label.': ' : '').$s->text;
    }

    private function spoken(Collection $segs): Collection
    {
        return $segs->where('kind', '!=', 'no_speech')->values();
    }

    private function status(Evidence $e): string
    {
        $t = $e->transcription;

        return $t->validated_at ? 'Divalidasi pemeriksa pada '.Format::date($t->validated_at).'.' : 'HASIL AI YANG BELUM DIVALIDASI PEMERIKSA.';
    }

    private function txt(Evidence $e, Collection $segs): string
    {
        return "TRANSKRIPSI {$e->evidence_number}\nBerkas: {$e->file->original_name}\nSHA-256: {$e->file->sha256}\nStatus: ".$this->status($e)."\n\n".$segs->map(fn ($s) => '['.Format::time($s->start_time).' - '.Format::time($s->end_time).'] '.$this->line($s))->implode("\n")."\n";
    }

    private function csv(array $head, Collection $rows): string
    {
        $f = fopen('php://temp', 'w+');
        fwrite($f, "\xEF\xBB\xBF"); // agar Excel mengenali UTF-8
        // Awalan ' mencegah spreadsheet menjalankan isi transkripsi sebagai rumus.
        $safe = fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) && $v !== '-' ? "'".$v : $v;
        foreach ([$head, ...$rows->all()] as $r) {
            fputcsv($f, array_map($safe, $r), ',', '"', '');
        }
        rewind($f);

        return stream_get_contents($f);
    }

    private function xlsx(Evidence $e, Collection $segs): string
    {
        $x = new Spreadsheet;
        $s = $x->getActiveSheet()->setTitle('Transkripsi');
        $s->setCellValueExplicit('A1', "Transkripsi {$e->evidence_number}. ".$this->status($e), DataType::TYPE_STRING);
        foreach (['No', 'Mulai', 'Selesai', 'Pembicara', 'Percakapan'] as $c => $h) {
            $s->setCellValue([$c + 1, 3], $h);
        }
        foreach ($segs->values() as $i => $seg) {
            foreach ($this->row($seg, $i) as $c => $v) {
                $s->setCellValueExplicit([$c + 1, $i + 4], $v, $c === 0 ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
            }
        }
        $s->getStyle('A3:E3')->getFont()->setBold(true);
        foreach (['A' => 6, 'B' => 15, 'C' => 15, 'D' => 18, 'E' => 90] as $c => $w) {
            $s->getColumnDimension($c)->setWidth($w);
        }
        $s->getStyle('E4:E'.(count($segs) + 4))->getAlignment()->setWrapText(true);
        $s->freezePane('A4');
        ob_start();
        (new Xlsx($x))->save('php://output');
        $x->disconnectWorksheets();

        return ob_get_clean();
    }

    private function docx(Evidence $e, Collection $segs): string
    {
        $w = $this->word();
        $s = $w->addSection(['orientation' => 'landscape']);
        $s->addTitle("Transkripsi {$e->evidence_number}", 1);
        $s->addText("Berkas {$e->file->original_name}. ".$this->status($e));
        $t = $s->addTable(['borderSize' => 4, 'borderColor' => 'B8C0C8', 'cellMargin' => 70]);
        $width = [700, 1700, 1700, 1900, 8000];
        $t->addRow(null, ['tblHeader' => true]);
        foreach (['No', 'Mulai', 'Selesai', 'Pembicara', 'Percakapan'] as $i => $h) {
            $t->addCell($width[$i], ['bgColor' => 'E6ECEF'])->addText($h, ['bold' => true]);
        }
        foreach ($segs->values() as $i => $seg) {
            $t->addRow(null, ['cantSplit' => true]);
            foreach ($this->row($seg, $i) as $c => $v) {
                $t->addCell($width[$c])->addText((string) $v);
            }
        }

        return $this->save($w);
    }

    private function word(): PhpWord
    {
        WordSettings::setOutputEscapingEnabled(true);
        $w = new PhpWord;
        $w->setDefaultFontName('Calibri');
        $w->setDefaultFontSize(11);
        foreach ([1 => 16, 2 => 13, 3 => 11] as $l => $size) {
            $w->addTitleStyle($l, ['bold' => true, 'size' => $size], ['spaceBefore' => 200, 'spaceAfter' => 100]);
        }

        return $w;
    }

    private function save(PhpWord $w): string
    {
        $f = tempnam(sys_get_temp_dir(), 'docx');
        IOFactory::createWriter($w, 'Word2007')->save($f);
        $b = file_get_contents($f);
        unlink($f);

        return $b;
    }

    private function pdfOf(string $view, Evidence $e, string $title, array $extra = [], bool $landscape = false): string
    {
        $inst = InstitutionSetting::current();

        return $this->pdf->render([['html' => view($view, $extra + $this->reports->evidenceData($e) + ['inst' => $inst, 'title' => $title])->render(), 'landscape' => $landscape]],
            ['title' => "$title {$e->evidence_number}", 'header' => "{$inst->name}   |   $title   |   {$e->evidence_number}", 'footer' => 'Dicetak '.Format::date(now())]);
    }

    private function json(Evidence $e): array
    {
        $d = $this->reports->evidenceData($e);

        return ['aplikasi' => 'Audio Forensic AI '.config('afai.version'), 'diekspor' => now()->toIso8601String(), 'barang_bukti' => ['nomor' => $e->evidence_number, 'berkas' => $e->file->original_name, 'sha256' => $e->file->sha256, 'sha512' => $e->file->sha512, 'integritas' => $e->integrity_status],
            'catatan' => 'Hasil analisis adalah alat bantu dan memerlukan validasi pemeriksa.',
            'analisis' => collect($d['r'])->filter()->map(fn ($r) => ['metode' => $r->method, 'keterbatasan' => $r->limitations, 'waktu' => $r->created_at->toIso8601String(), 'data' => $r->data])->all(),
            'transkripsi' => $d['transcription'] ? ['mesin' => $d['transcription']->engine, 'model' => $d['transcription']->model, 'bahasa' => $d['transcription']->language, 'divalidasi' => $d['transcription']->validated_at?->toIso8601String(),
                'segmen' => $d['segments']->map(fn ($s) => ['mulai' => $s->start_time, 'selesai' => $s->end_time, 'pembicara' => $s->speaker?->label, 'teks' => $s->text, 'jenis' => $s->kind, 'dikoreksi' => $s->is_edited])->all()] : null,
            'temuan' => $d['findings']->map(fn ($f) => $f->only(['type', 'label', 'start_time', 'end_time', 'category', 'method', 'parameters', 'evidence', 'limitations', 'examiner_note', 'examiner_category']))->all()];
    }
}
