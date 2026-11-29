<?php

namespace Tests\Feature\Finance;

use App\Actions\Finance\SaveBudgetItem;
use App\Actions\Finance\SaveFinanceTransaction;
use App\Enums\CommitteeRoleKind;
use App\Enums\FinanceKind;
use App\Models\BudgetItem;
use App\Models\Division;
use App\Models\Event;
use App\Models\FinanceTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\Concerns\BuildsCommittees;
use Tests\TestCase;

/**
 * "Laporan Keuangan" as an Excel file: the same figures as the Keuangan tab, for the whole
 * event or one bidang/seksi.
 */
class FinanceExportTest extends TestCase
{
    use BuildsCommittees;
    use LazilyRefreshDatabase;

    private Event $event;

    private Division $konsumsi;

    private Division $acara;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-01 05:00:00');
        $this->setUpCommittees();
        $this->event = $this->makeEvent(['code' => 'NATAL-26']);
        $this->konsumsi = $this->makeDivision($this->event, 'Seksi Konsumsi');
        $this->acara = $this->makeDivision($this->event, 'Seksi Acara');
        $this->member = User::factory()->create();
        $this->seat($this->member, $this->event, CommitteeRoleKind::DivisionMember, $this->konsumsi);

        $saveItem = $this->app->make(SaveBudgetItem::class);
        $pos = $saveItem->handle($this->event, new BudgetItem, ['title' => 'Konsumsi gladi', 'amount' => 0], $this->konsumsi->id, null, $this->organizer);
        $nasi = $saveItem->handle($this->event, new BudgetItem, ['title' => 'Nasi kotak', 'quantity' => '50', 'unit' => 'porsi', 'unit_price' => 25000], null, $pos->id, $this->organizer);

        $record = fn (FinanceKind $kind, string $date, string $description, int $amount, ?int $itemId = null, ?int $divisionId = null) => $this->app->make(SaveFinanceTransaction::class)
            ->handle($this->event, new FinanceTransaction, $kind, ['occurred_on' => $date, 'description' => $description, 'amount' => $amount, 'party' => null, 'notes' => null], $itemId, $divisionId, [], $this->organizer);
        $record(FinanceKind::Income, '2026-11-01', 'Kas gereja', 5000000);
        $record(FinanceKind::Expense, '2026-11-10', 'Nasi kotak gladi', 1300000, $nasi->id);
        $record(FinanceKind::Expense, '2026-11-12', 'Sewa kostum', 700000, null, $this->acara->id);
    }

    private function workbook(TestResponse $response): Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'laporan').'.xlsx';
        file_put_contents($path, $response->streamedContent());

        return IOFactory::load($path);
    }

    public function test_every_member_downloads_the_whole_report_as_excel(): void
    {
        $response = $this->actingAs($this->member)->get(route('events.finance.export', $this->event))
            ->assertOk()
            ->assertDownload('Laporan-Keuangan-NATAL-26-20261201.xlsx');

        $book = $this->workbook($response);
        $this->assertSame(['Ringkasan', 'Buku Kas', 'Anggaran per Seksi'], $book->getSheetNames());

        $cashbook = $book->getSheetByName('Buku Kas');
        $this->assertSame(['Kas gereja', 'Nasi kotak gladi', 'Sewa kostum'], [$cashbook->getCell('C2')->getValue(), $cashbook->getCell('C3')->getValue(), $cashbook->getCell('C4')->getValue()]);
        $this->assertSame([5000000, 3700000, 3000000], [$cashbook->getCell('I2')->getValue(), $cashbook->getCell('I3')->getValue(), $cashbook->getCell('I4')->getValue()]);
        $this->assertSame([5000000, 2000000, 3000000], [$cashbook->getCell('G5')->getCalculatedValue(), $cashbook->getCell('H5')->getCalculatedValue(), $cashbook->getCell('I6')->getCalculatedValue()]);
        $this->assertSame('Di luar anggaran', $cashbook->getCell('E4')->getValue());

        $budget = $book->getSheetByName('Anggaran per Seksi');
        $this->assertSame(['Seksi Acara', 'Di luar anggaran', 700000], [$budget->getCell('A1')->getValue(), $budget->getCell('B3')->getValue(), $budget->getCell('G3')->getValue()]);
        $this->assertSame('Seksi Konsumsi', $budget->getCell('A6')->getValue());
        $this->assertSame(['1.1', '    Nasi kotak', 50.0, 'porsi', 25000, 1250000, 1300000, -50000], $budget->rangeToArray('A9:H9', null, false, false)[0]);
    }

    public function test_the_report_of_one_seksi_holds_only_that_seksi(): void
    {
        $book = $this->workbook($this->actingAs($this->member)->get(route('events.finance.export', [$this->event, 'seksi' => $this->konsumsi->id]))
            ->assertOk()
            ->assertDownload('Laporan-Keuangan-NATAL-26-Seksi-Konsumsi-20261201.xlsx'));

        $cashbook = $book->getSheetByName('Buku Kas');
        $this->assertSame('Nasi kotak gladi', $cashbook->getCell('C2')->getValue());
        $this->assertSame('Jumlah', $cashbook->getCell('A3')->getValue());
        $this->assertSame(1300000, $cashbook->getCell('F3')->getCalculatedValue());
        $this->assertStringContainsString('Seksi Konsumsi', $book->getSheetByName('Ringkasan')->getCell('A2')->getValue());
        $this->assertSame('Seksi Konsumsi', $book->getSheetByName('Anggaran per Seksi')->getCell('A1')->getValue());
    }
}
