<?php

namespace App\Services;

use App\Enums\FinanceKind;
use App\Models\Event;
use App\Models\FinanceTransaction;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * "Laporan Keuangan" as an Excel workbook: Ringkasan (totals and the recap per division),
 * Buku Kas (debit, kredit, saldo) and Anggaran per Seksi (pos and rincian against spending).
 *
 * Every figure comes from FinanceReport, so the file matches the Keuangan tab. Amounts are real
 * numbers with a thousands format and dates are Excel dates, so the file can be summed and
 * sorted. With a division chosen the workbook holds that division only, like the page.
 */
class FinanceExport
{
    private const MONEY = '#,##0;(#,##0);"-"';

    private const HEADER_FILL = 'FFE8EEF6';

    private const TOTAL_FILL = 'FFF3F4F6';

    public function __construct(
        private FinanceReport $report,
        private DisplayTime $time,
    ) {}

    /**
     * @param  array<string, mixed>|null  $division  a division row of FinanceReport::build(), or null for all
     */
    public function workbook(Event $event, ?array $division): Spreadsheet
    {
        $report = $this->report->build($event);
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()->setTitle('Laporan Keuangan '.$event->name)->setCreator('Organizer');

        $this->summarySheet($spreadsheet->getActiveSheet(), $event, $report, $division);
        $this->cashbookSheet($spreadsheet->createSheet(), $event, $division);
        $this->budgetSheet($spreadsheet->createSheet(), $report, $division);
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth(1)->setFitToHeight(0);
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * "Laporan-Keuangan-DEMO-NATAL-2026-Seksi-Acara-20261129.xlsx"
     *
     * @param  array<string, mixed>|null  $division
     */
    public function filename(Event $event, ?array $division): string
    {
        $parts = array_filter(['Laporan Keuangan', $event->code, $division['name'] ?? null, now($this->time->timezone())->format('Ymd')]);

        return str_replace(' ', '-', preg_replace('/[^A-Za-z0-9 _-]/', '', implode(' ', $parts))).'.xlsx';
    }

    public function writer(Spreadsheet $spreadsheet): Xlsx
    {
        return new Xlsx($spreadsheet);
    }

    /**
     * @param  array<string, mixed>  $report
     * @param  array<string, mixed>|null  $division
     */
    private function summarySheet(Worksheet $sheet, Event $event, array $report, ?array $division): void
    {
        $sheet->setTitle('Ringkasan');
        $totals = $report['totals'];

        $sheet->setCellValue('A1', 'Laporan Keuangan');
        $sheet->setCellValue('A2', $event->name.($division ? ' · '.$division['name'] : ''));
        $sheet->setCellValue('A3', 'Diunduh '.now($this->time->timezone())->locale('id')->translatedFormat('j F Y H.i').' · '.$event->dateRangeLabel());
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A3')->getFont()->setItalic(true)->getColor()->setARGB('FF646970');

        $figures = $division === null
            ? [
                ['Total anggaran', $totals['planned']],
                ['Sudah terpakai', $totals['spent']],
                ['Pengeluaran di luar anggaran', $totals['unbudgeted']],
                ['Total pemasukan', $totals['income']],
                ['Total pengeluaran', $totals['spent']],
                ['Saldo kas (pemasukan dikurangi pengeluaran)', $totals['balance']],
            ]
            : [
                ['Anggaran '.$division['name'], $division['planned']],
                ['Sudah terpakai', $division['spent']],
                ['Pengeluaran di luar anggaran', $division['unbudgeted']],
                ['Sisa anggaran', $division['remaining']],
            ];

        $row = 5;
        foreach ($figures as [$label, $value]) {
            $sheet->setCellValue('A'.$row, $label);
            $sheet->setCellValue('B'.$row, $value);
            $sheet->getStyle('B'.$row)->getNumberFormat()->setFormatCode(self::MONEY);
            $row++;
        }
        $sheet->getStyle('A'.($row - 1).':B'.($row - 1))->getFont()->setBold(true);

        $row += 1;
        $sheet->setCellValue('A'.$row, 'Rekap per Seksi');
        $sheet->getStyle('A'.$row)->getFont()->setBold(true)->setSize(12);
        $row++;
        $header = $row;
        $this->headerRow($sheet, $row, ['Bidang/Seksi', 'Anggaran (Rp)', 'Terpakai (Rp)', 'Sisa (Rp)', 'Realisasi']);

        $divisions = collect($report['divisions'])
            ->filter(fn (array $line): bool => ($division === null || $line['id'] === $division['id']) && ($line['planned'] > 0 || $line['spent'] > 0));

        foreach ($divisions as $line) {
            $row++;
            $sheet->fromArray([$line['name'], $line['planned'], $line['spent'], $line['remaining'], $line['percent'] === null ? null : $line['percent'] / 100], null, 'A'.$row, true);
        }

        $row++;
        $first = $header + 1;
        $last = $row - 1;
        $sheet->setCellValue('A'.$row, 'Jumlah');
        foreach (['B', 'C', 'D'] as $column) {
            $sheet->setCellValue($column.$row, $last >= $first ? "=SUM({$column}{$first}:{$column}{$last})" : 0);
        }
        $sheet->setCellValue('E'.$row, "=IF(B{$row}>0,C{$row}/B{$row},\"\")");
        $this->totalRow($sheet, 'A'.$row.':E'.$row);

        $sheet->getStyle("B{$first}:D{$row}")->getNumberFormat()->setFormatCode(self::MONEY);
        $sheet->getStyle("E{$first}:E{$row}")->getNumberFormat()->setFormatCode('0%');
        $this->box($sheet, "A{$header}:E{$row}");
        $this->widths($sheet, ['A' => 46, 'B' => 18, 'C' => 18, 'D' => 18, 'E' => 12]);
    }

    /**
     * @param  array<string, mixed>|null  $division
     */
    private function cashbookSheet(Worksheet $sheet, Event $event, ?array $division): void
    {
        $sheet->setTitle('Buku Kas');
        $filtered = $division !== null;
        $columns = $filtered
            ? ['No', 'Tanggal', 'Uraian', 'Pos anggaran', 'Pihak', 'Kredit / Keluar (Rp)', 'Jumlah terpakai (Rp)']
            : ['No', 'Tanggal', 'Uraian', 'Seksi', 'Pos anggaran', 'Pihak', 'Debit / Masuk (Rp)', 'Kredit / Keluar (Rp)', 'Saldo (Rp)'];
        $lastColumn = $filtered ? 'G' : 'I';
        $this->headerRow($sheet, 1, $columns);
        $sheet->freezePane('A2');

        $query = $event->transactions()->with(['budgetItem:id,title', 'division:id,name'])->orderBy('occurred_on')->orderBy('id');

        if ($filtered) {
            $query->where('kind', FinanceKind::Expense)->when(
                $division['id'] === null,
                fn ($inner) => $inner->whereNull('division_id'),
                fn ($inner) => $inner->where('division_id', $division['id']),
            );
        }

        $row = 1;
        $number = 0;
        $running = 0;

        foreach ($query->lazy(500) as $transaction) {
            /** @var FinanceTransaction $transaction */
            $row++;
            $number++;
            $isIncome = $transaction->kind === FinanceKind::Income;
            $running += $filtered ? $transaction->amount : ($isIncome ? $transaction->amount : -$transaction->amount);
            $budget = $isIncome ? null : ($transaction->budgetItem?->title ?? 'Di luar anggaran');
            $date = ExcelDate::PHPToExcel(CarbonImmutable::parse($transaction->occurred_on->toDateString()));

            $values = $filtered
                ? [$number, $date, $transaction->description, $budget, $transaction->party, $transaction->amount, $running]
                : [
                    $number,
                    $date,
                    $transaction->description,
                    $isIncome ? 'Dana masuk' : ($transaction->division?->name ?? FinanceReport::CORE_TEAM),
                    $budget,
                    $transaction->party,
                    $isIncome ? $transaction->amount : null,
                    $isIncome ? null : $transaction->amount,
                    $running,
                ];

            $sheet->fromArray($values, null, 'A'.$row, true);
        }

        $first = 2;
        $last = $row;
        $row++;
        $sheet->setCellValue('A'.$row, 'Jumlah');
        $moneyColumns = $filtered ? ['F'] : ['G', 'H'];

        foreach ($moneyColumns as $column) {
            $sheet->setCellValue($column.$row, $last >= $first ? "=SUM({$column}{$first}:{$column}{$last})" : 0);
        }

        $sheet->setCellValue(($filtered ? 'G' : 'I').$row, $filtered ? "=F{$row}" : "=G{$row}-H{$row}");
        $this->totalRow($sheet, "A{$row}:{$lastColumn}{$row}");

        if (! $filtered) {
            $row++;
            $sheet->setCellValue('A'.$row, 'Saldo akhir (dana masuk dikurangi dana keluar)');
            $sheet->setCellValue('I'.$row, '=I'.($row - 1));
            $this->totalRow($sheet, "A{$row}:I{$row}");
            $sheet->getStyle("A{$row}:I{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFE9F6EF');
        }

        $sheet->getStyle("B{$first}:B{$row}")->getNumberFormat()->setFormatCode('d mmm yyyy');
        $sheet->getStyle(($filtered ? 'F' : 'G').$first.':'.$lastColumn.$row)->getNumberFormat()->setFormatCode(self::MONEY);
        $sheet->getStyle("A{$first}:A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $this->box($sheet, "A1:{$lastColumn}{$row}");
        $this->widths($sheet, $filtered
            ? ['A' => 6, 'B' => 14, 'C' => 44, 'D' => 30, 'E' => 24, 'F' => 18, 'G' => 20]
            : ['A' => 6, 'B' => 14, 'C' => 44, 'D' => 24, 'E' => 30, 'F' => 24, 'G' => 18, 'H' => 18, 'I' => 18]);
    }

    /**
     * @param  array<string, mixed>  $report
     * @param  array<string, mixed>|null  $division
     */
    private function budgetSheet(Worksheet $sheet, array $report, ?array $division): void
    {
        $sheet->setTitle('Anggaran per Seksi');
        $row = 0;

        foreach ($report['divisions'] as $line) {
            if (($division !== null && $line['id'] !== $division['id']) || ($line['positions'] === [] && $line['unbudgeted'] === 0)) {
                continue;
            }

            $row += $row === 0 ? 1 : 2;
            $sheet->setCellValue('A'.$row, $line['name']);
            $sheet->getStyle('A'.$row)->getFont()->setBold(true)->setSize(12);
            $row++;
            $header = $row;
            $this->headerRow($sheet, $row, ['No', 'Uraian', 'Volume', 'Satuan', 'Harga satuan (Rp)', 'Anggaran (Rp)', 'Terpakai (Rp)', 'Sisa (Rp)']);

            foreach ($line['positions'] as $index => $pos) {
                foreach ([$pos, ...$pos['rincian']] as $offset => $entry) {
                    $row++;
                    $item = $entry['item'];
                    $isPos = $offset === 0;
                    $sheet->fromArray([
                        $isPos ? (string) ($index + 1) : ($index + 1).'.'.$offset,
                        ($isPos ? '' : '    ').$item->title,
                        $item->quantity === null ? null : (float) $item->quantity,
                        $item->unit,
                        $item->unit_price,
                        $entry['planned'],
                        $entry['spent'],
                        $entry['remaining'],
                    ], null, 'A'.$row, true);
                    // "1.10" must stay text, or Excel turns it into the number 1.1.
                    $sheet->setCellValueExplicit('A'.$row, $isPos ? (string) ($index + 1) : ($index + 1).'.'.$offset, DataType::TYPE_STRING);

                    if ($isPos) {
                        $sheet->getStyle("A{$row}:H{$row}")->getFont()->setBold(true);
                    }

                    if ($entry['remaining'] < 0) {
                        $sheet->getStyle('H'.$row)->getFont()->getColor()->setARGB('FFD63638');
                    }
                }

                if ($pos['unallocated'] > 0) {
                    $row++;
                    $sheet->fromArray([null, '    Belum dirinci', null, null, null, $pos['unallocated'], null, null], null, 'A'.$row, true);
                    $sheet->getStyle('B'.$row)->getFont()->setItalic(true);
                }
            }

            if ($line['unbudgeted'] > 0) {
                $row++;
                $sheet->fromArray(['-', 'Di luar anggaran', null, null, null, null, $line['unbudgeted'], null], null, 'A'.$row, true);
            }

            $row++;
            $sheet->fromArray(['Jumlah '.$line['name'], null, null, null, null, $line['planned'], $line['spent'], $line['remaining']], null, 'A'.$row, true);
            $sheet->mergeCells("A{$row}:E{$row}");
            $this->totalRow($sheet, "A{$row}:H{$row}");
            $sheet->getStyle('E'.($header + 1).':H'.$row)->getNumberFormat()->setFormatCode(self::MONEY);
            $sheet->getStyle('C'.($header + 1).':C'.$row)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_GENERAL);
            $sheet->getStyle('A'.($header + 1).':A'.$row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $this->box($sheet, "A{$header}:H{$row}");
        }

        if ($row === 0) {
            $sheet->setCellValue('A1', 'Belum ada anggaran.');
        }

        $this->widths($sheet, ['A' => 8, 'B' => 44, 'C' => 10, 'D' => 12, 'E' => 18, 'F' => 18, 'G' => 18, 'H' => 18]);
    }

    /**
     * @param  list<string>  $labels
     */
    private function headerRow(Worksheet $sheet, int $row, array $labels): void
    {
        $sheet->fromArray($labels, null, 'A'.$row);
        $range = 'A'.$row.':'.chr(ord('A') + count($labels) - 1).$row;
        $style = $sheet->getStyle($range);
        $style->getFont()->setBold(true);
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(self::HEADER_FILL);
        $style->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
    }

    private function totalRow(Worksheet $sheet, string $range): void
    {
        $style = $sheet->getStyle($range);
        $style->getFont()->setBold(true);
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(self::TOTAL_FILL);
        $style->getBorders()->getTop()->setBorderStyle(Border::BORDER_MEDIUM);
    }

    private function box(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFDCDCDE');
    }

    /**
     * @param  array<string, int>  $widths
     */
    private function widths(Worksheet $sheet, array $widths): void
    {
        foreach ($widths as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
    }
}
