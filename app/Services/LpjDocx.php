<?php

namespace App\Services;

use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\SimpleType\Jc;

/**
 * The LPJ as a Word file (.docx), from LpjContent (the same content as the PDF), so the
 * committee can still edit it before printing.
 */
class LpjDocx
{
    private const FONT = 'Calibri';

    private const MUTED = '646970';

    private const BORDER = 'DCDCDE';

    private const HEADER_FILL = 'F0F0F1';

    /**
     * Photo width in points, two photos side by side on A4 with 2 cm margins.
     */
    private const PHOTO_WIDTH = 215;

    public function __construct(
        private LpjContent $content,
        private DisplayTime $time,
    ) {}

    /**
     * Writes the LPJ to a temporary file and returns its path; the caller deletes it.
     */
    public function write(User $viewer, Event $event): string
    {
        $content = $this->content->build($viewer, $event);
        Settings::setOutputEscapingEnabled(true);

        $word = new PhpWord;
        $word->setDefaultFontName(self::FONT);
        $word->setDefaultFontSize(10.5);
        $word->addTitleStyle(1, ['size' => 14, 'bold' => true], ['spaceBefore' => 360, 'spaceAfter' => 120, 'borderBottomSize' => 12, 'borderBottomColor' => '1D2327']);
        $word->addTitleStyle(2, ['size' => 11.5, 'bold' => true], ['spaceBefore' => 240, 'spaceAfter' => 80, 'keepNext' => true]);
        $word->getDocInfo()->setTitle('LPJ '.$event->name)->setCreator($viewer->name);

        $margins = ['marginTop' => 1134, 'marginBottom' => 1247, 'marginLeft' => 1134, 'marginRight' => 1134];
        $section = $word->addSection($margins);
        $this->cover($section, $content['closeout']);

        $section = $word->addSection(['breakType' => 'nextPage', ...$margins]);
        $section->addFooter()->addPreserveText('Halaman {PAGE} dari {NUMPAGES}', ['size' => 8, 'color' => self::MUTED], ['alignment' => Jc::END]);
        $this->overview($section, $content['closeout']);
        $this->committee($section, $content['closeout']['committee']);
        $this->results($section, $content['closeout']);
        $this->acara($section, $content['closeout']['acara'], $content['photos']['sessions']);
        $this->divisionReports($section, $content['closeout']['reports'], $content['photos']['divisions']);
        $this->finance($section, $content['closeout']['finance'], $content['cashbook']);
        $this->evaluation($section, $content['closeout']);
        $this->signatures($section, $content['closeout']['committee']['core']);
        $section->addText('Dibuat dari '.config('app.brand.name').' - '.config('app.brand.tagline').', '.$this->time->format(now()).'.', ['size' => 8, 'color' => self::MUTED], ['spaceBefore' => 360]);

        $path = tempnam(sys_get_temp_dir(), 'lpj');
        IOFactory::createWriter($word, 'Word2007')->save($path);

        return $path;
    }

    /**
     * "lpj-perayaan-natal-2026.docx"
     */
    public function filename(Event $event): string
    {
        return 'lpj-'.Str::slug($event->name).'.docx';
    }

    /**
     * @param  array<string, mixed>  $closeout
     */
    private function cover(Section $section, array $closeout): void
    {
        $event = $closeout['event'];
        $center = ['alignment' => Jc::CENTER];

        $section->addTextBreak(8);
        $section->addText(Str::upper((string) $event['organization']), ['size' => 9, 'color' => self::MUTED], $center);
        $section->addText('Laporan Pertanggungjawaban', ['size' => 20, 'bold' => true], ['alignment' => Jc::CENTER, 'spaceBefore' => 240]);
        $section->addText($event['name'], ['size' => 15, 'bold' => true], $center);
        $section->addText($event['date_label'].($event['venue'] ? ' · '.$event['venue'] : ''), ['color' => '50575E'], ['alignment' => Jc::CENTER, 'spaceBefore' => 200]);
        $section->addText('Dicetak '.$closeout['printed_at'], ['color' => self::MUTED], $center);
    }

    /**
     * @param  array<string, mixed>  $closeout
     */
    private function overview(Section $section, array $closeout): void
    {
        $event = $closeout['event'];
        $section->addTitle('1. Gambaran Umum', 1);

        $facts = $section->addTable(['cellMarginRight' => 200]);
        foreach (array_filter(['Nama kegiatan' => $event['name'], 'Tanggal' => $event['date_label'], 'Tempat' => $event['venue']]) as $label => $value) {
            $facts->addRow();
            $facts->addCell(2000)->addText($label, ['color' => self::MUTED]);
            $facts->addCell(7500)->addText($value);
        }

        if (filled($event['description'])) {
            $this->paragraphs($section, $event['description']);
        }

        if ($event['sessions'] !== []) {
            $section->addTitle('Rangkaian acara', 2);
            $this->table($section, ['Acara', 'Tanggal', 'Waktu', 'Tempat'], array_map(
                fn (array $session): array => [$session['title'], $session['date_label'], $session['time_label'] ?? '-', $session['location'] ?? '-'],
                $event['sessions'],
            ));
        }
    }

    /**
     * @param  array{core: list<array<string, string>>, divisions: list<array{name: string, people: list<array<string, string>>}>}  $committee
     */
    private function committee(Section $section, array $committee): void
    {
        $section->addTitle('2. Susunan Panitia', 1);
        $table = $this->table($section, ['Jabatan', 'Nama'], array_map(fn (array $person): array => [$person['role'], $person['name']], $committee['core']));

        foreach ($committee['divisions'] as $division) {
            $table->addRow();
            $table->addCell(9500, ['gridSpan' => 2, 'bgColor' => 'F6F7F7'])->addText($division['name'], ['bold' => true]);

            if ($division['people'] === []) {
                $table->addRow();
                $table->addCell(9500, ['gridSpan' => 2])->addText('Belum ada anggota.', ['color' => self::MUTED]);
            }

            foreach ($division['people'] as $person) {
                $table->addRow();
                $table->addCell(3800)->addText($person['role']);
                $table->addCell(5700)->addText($person['name']);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $closeout
     */
    private function results(Section $section, array $closeout): void
    {
        $section->addTitle('3. Hasil Kegiatan', 1);
        $report = $closeout['event_report']['report'];

        if ($report === null) {
            $section->addText('Laporan umum belum ditulis.', ['color' => self::MUTED]);

            return;
        }

        $this->labelled($section, 'Ringkasan', $report['summary']);

        if ($closeout['event']['objectives'] !== []) {
            $section->addText('Tujuan dan sasaran', ['bold' => true], ['spaceBefore' => 120]);
            $this->table($section, ['Jenis', 'Uraian', 'Target'], array_map(
                fn (array $objective): array => [$objective['type'], $objective['description'], $objective['target'] ?? '-'],
                $closeout['event']['objectives'],
            ));
        }

        $this->labelled($section, 'Capaian', $report['achievements']);
        $this->labelled($section, 'Kendala', $report['obstacles']);
        $this->labelled($section, 'Rekomendasi', $report['recommendations']);
        $this->byline($section, $report);
    }

    /**
     * @param  list<array<string, mixed>>  $acara
     * @param  array<int, list<string>>  $photos
     */
    private function acara(Section $section, array $acara, array $photos): void
    {
        $section->addTitle('4. Pelaksanaan Acara', 1);

        if ($acara === []) {
            $section->addText('Event ini tidak punya rangkaian acara.', ['color' => self::MUTED]);

            return;
        }

        foreach ($acara as $row) {
            $section->addTitle($row['title'], 2);
            $section->addText(collect([$row['date_label'], $row['time_label'], $row['location']])->filter()->join(' · '), ['color' => self::MUTED]);

            if ($row['report'] === null) {
                $section->addText('Laporan acara belum ditulis.', ['color' => self::MUTED]);

                continue;
            }

            if ($row['report']['attendance'] !== null) {
                $this->labelled($section, 'Jumlah hadir', number_format($row['report']['attendance'], 0, ',', '.').' orang');
            }

            $this->labelled($section, 'Jalannya acara', $row['report']['summary']);
            $this->labelled($section, 'Catatan', $row['report']['notes']);
            $this->photos($section, $photos[$row['id']] ?? []);
            $this->byline($section, $row['report']);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $reports
     * @param  array<int, list<string>>  $photos
     */
    private function divisionReports(Section $section, array $reports, array $photos): void
    {
        $section->addTitle('5. Laporan Seksi', 1);

        foreach ($reports as $row) {
            $section->addTitle($row['name'], 2);

            if ($row['report'] === null) {
                $section->addText('Laporan belum ditulis.', ['color' => self::MUTED]);

                continue;
            }

            $this->labelled($section, 'Yang sudah dikerjakan', $row['report']['summary']);
            $this->labelled($section, 'Kendala', $row['report']['obstacles']);
            $this->labelled($section, 'Saran untuk tahun depan', $row['report']['recommendations']);
            $this->photos($section, $photos[$row['id']] ?? []);
            $this->byline($section, $row['report']);
        }
    }

    /**
     * @param  array<string, mixed>  $finance
     * @param  list<array<string, mixed>>  $cashbook
     */
    private function finance(Section $section, array $finance, array $cashbook): void
    {
        $totals = $finance['totals'];
        $section->addTitle('6. Laporan Keuangan', 1);
        $this->table($section, ['Uraian', 'Jumlah'], [
            ['Total anggaran', $totals['planned_label']],
            ['Dana masuk', $totals['income_label']],
            ['Pengeluaran', $totals['spent_label']],
            ['Saldo akhir', $totals['balance_label']],
        ], moneyColumns: [1], boldLastRow: true);

        if ($finance['divisions'] !== []) {
            $section->addTitle('Anggaran dan realisasi per seksi', 2);
            $this->table($section, ['Seksi', 'Anggaran', 'Terpakai', 'Sisa'], array_map(
                fn (array $division): array => [$division['name'], $division['planned_label'], $division['spent_label'], FinanceReport::rupiah($division['planned'] - $division['spent'])],
                $finance['divisions'],
            ), moneyColumns: [1, 2, 3]);
        }

        $section->addTitle('Buku kas', 2);

        if ($cashbook === []) {
            $section->addText('Tidak ada dana masuk atau pengeluaran.', ['color' => self::MUTED]);

            return;
        }

        $this->table($section, ['Tanggal', 'Uraian', 'Seksi / pos', 'Masuk', 'Keluar', 'Saldo'], array_map(
            fn (array $entry): array => [$entry['date'], $entry['description'].($entry['receipts'] > 0 ? ' (nota)' : ''), $entry['where'], $entry['debit'], $entry['credit'], $entry['balance']],
            $cashbook,
        ), moneyColumns: [3, 4, 5], fontSize: 8.5);
        $section->addText('Nota tersimpan di aplikasi pada transaksi yang bertanda (nota).', ['size' => 8.5, 'color' => self::MUTED]);
    }

    /**
     * @param  array<string, mixed>  $closeout
     */
    private function evaluation(Section $section, array $closeout): void
    {
        $work = $closeout['work'];
        $section->addTitle('7. Evaluasi', 1);
        $this->table($section, ['Uraian', 'Hasil'], [
            ['Pekerjaan selesai', ($work['percent'] === null ? '-' : $work['percent'].'%')." ({$work['done']} dari {$work['total']} tugas)"],
            ['Tugas terlambat saat dicetak', (string) $work['overdue']],
            ['Rapat yang diadakan', (string) $closeout['meetings']['held']],
            ['Rapat tanpa notulen', (string) count($closeout['meetings']['without_minutes'])],
        ]);

        if ($closeout['divisions'] !== []) {
            $section->addTitle('Pekerjaan per seksi', 2);
            $this->table($section, ['Seksi', 'Selesai', 'Tugas', 'Terlambat'], array_map(
                fn (array $division): array => [$division['name'], $division['percent'] === null ? '-' : $division['percent'].'%', "{$division['done']} dari {$division['total']}", (string) $division['overdue']],
                $closeout['divisions'],
            ));
        }

        if ($closeout['recommendations'] !== []) {
            $section->addTitle('Saran untuk tahun depan', 2);
            $this->table($section, ['Dari', 'Saran'], array_map(fn (array $item): array => [$item['division'], $item['text']], $closeout['recommendations']));
        }
    }

    /**
     * @param  list<array{kind: string, name: string}>  $core
     */
    private function signatures(Section $section, array $core): void
    {
        $section->addTextBreak(2);
        $table = $section->addTable(['alignment' => Jc::CENTER]);
        $table->addRow();

        foreach (['chair' => 'Ketua', 'secretary' => 'Sekretaris', 'treasurer' => 'Bendahara'] as $kind => $title) {
            $cell = $table->addCell(3166);
            $cell->addText($title, [], ['alignment' => Jc::CENTER]);
            $cell->addTextBreak(3);
            $cell->addText('( '.(collect($core)->firstWhere('kind', $kind)['name'] ?? '....................').' )', [], ['alignment' => Jc::CENTER]);
        }
    }

    /**
     * A bordered table with a grey header row; text with line breaks stays on separate lines.
     *
     * @param  list<string>  $headers
     * @param  list<list<string>>  $rows
     * @param  list<int>  $moneyColumns  right-aligned columns
     */
    private function table(Section $section, array $headers, array $rows, array $moneyColumns = [], bool $boldLastRow = false, float $fontSize = 9.5): Table
    {
        $width = (int) floor(9500 / count($headers));
        $table = $section->addTable(['borderSize' => 4, 'borderColor' => self::BORDER, 'cellMargin' => 70, 'width' => 100 * 50, 'unit' => 'pct']);
        $table->addRow(null, ['tblHeader' => true]);

        foreach ($headers as $index => $header) {
            $table->addCell($width, ['bgColor' => self::HEADER_FILL])->addText($header, ['bold' => true, 'size' => $fontSize - 1], ['alignment' => in_array($index, $moneyColumns, true) ? Jc::END : Jc::START]);
        }

        foreach ($rows as $number => $row) {
            $isBold = $boldLastRow && $number === array_key_last($rows);
            $table->addRow(null, ['cantSplit' => true]);

            foreach ($row as $index => $value) {
                $cell = $table->addCell($width, $isBold ? ['bgColor' => 'F6F7F7'] : []);
                $alignment = ['alignment' => in_array($index, $moneyColumns, true) ? Jc::END : Jc::START, 'spaceAfter' => 0];

                foreach (preg_split('/\R/', (string) $value) as $line) {
                    $cell->addText($line, ['size' => $fontSize, 'bold' => $isBold], $alignment);
                }
            }
        }

        $section->addTextBreak(1, ['size' => 4]);

        return $table;
    }

    /**
     * A bold label with the text under it; nothing when the text is empty.
     */
    private function labelled(Section $section, string $label, ?string $text): void
    {
        if (blank($text)) {
            return;
        }

        $section->addText($label, ['bold' => true], ['spaceBefore' => 120, 'spaceAfter' => 0, 'keepNext' => true]);
        $this->paragraphs($section, $text);
    }

    private function paragraphs(Section $section, string $text): void
    {
        foreach (preg_split('/\R/', $text) as $line) {
            $section->addText($line, [], ['spaceAfter' => 0]);
        }
    }

    /**
     * @param  list<string>  $photos  JPEG bytes
     */
    private function photos(Section $section, array $photos): void
    {
        if ($photos === []) {
            return;
        }

        $table = $section->addTable(['cellMargin' => 40]);

        foreach (array_chunk($photos, 2) as $pair) {
            $table->addRow(null, ['cantSplit' => true]);

            foreach ($pair as $jpeg) {
                $table->addCell(4750)->addImage($jpeg, ['width' => self::PHOTO_WIDTH]);
            }
        }
    }

    /**
     * @param  array{author: ?string, updated_label: string}  $report
     */
    private function byline(Section $section, array $report): void
    {
        $section->addText('Ditulis '.($report['author'] ?? '-').', '.$report['updated_label'], ['size' => 8.5, 'color' => self::MUTED], ['spaceBefore' => 80]);
    }
}
