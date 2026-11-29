<?php

namespace Tests\Feature\Finance;

use App\Enums\CommitteeRoleKind;
use App\Models\AuditLog;
use App\Models\BudgetItem;
use App\Models\Division;
use App\Models\Event;
use App\Models\FinanceTransaction;
use App\Models\User;
use App\Services\FinanceReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsCommittees;
use Tests\TestCase;

/**
 * Keuangan: the Bendahara keeps a budget per division split into rincian, and records income
 * and expenses against it. Everyone in the committee sees anggaran against realisasi.
 */
class FinanceTest extends TestCase
{
    use BuildsCommittees;
    use LazilyRefreshDatabase;

    private Event $event;

    private Division $konsumsi;

    private User $treasurer;

    private User $chair;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->travelTo('2026-12-01 05:00:00');
        $this->setUpCommittees();
        $this->event = $this->makeEvent();
        $this->konsumsi = $this->makeDivision($this->event, 'Seksi Konsumsi');
        $this->treasurer = User::factory()->create(['name' => 'Debora']);
        $this->seat($this->treasurer, $this->event, CommitteeRoleKind::Treasurer);
        $this->chair = User::factory()->create();
        $this->seat($this->chair, $this->event, CommitteeRoleKind::Chair);
        $this->member = User::factory()->create();
        $this->seat($this->member, $this->event, CommitteeRoleKind::DivisionMember, $this->konsumsi);
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function addBudget(User $actor, array $fields)
    {
        return $this->actingAs($actor)->postJson(route('events.finance.budget.insert', $this->event), $fields);
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function record(User $actor, array $fields)
    {
        return $this->actingAs($actor)->post(route('events.finance.transactions.insert', $this->event), [
            'kind' => 'expense',
            'occurred_on' => '2026-12-01',
            'description' => 'Belanja',
            ...$fields,
        ], ['Accept' => 'application/json']);
    }

    /**
     * A pos of Seksi Konsumsi with two rincian: 50 porsi × Rp25.000 and Rp500.000.
     *
     * @return array{0: BudgetItem, 1: BudgetItem, 2: BudgetItem}
     */
    private function konsumsiBudget(): array
    {
        $this->addBudget($this->treasurer, ['title' => 'Konsumsi', 'division_id' => $this->konsumsi->id, 'amount' => '2.000.000'])->assertCreated();
        $pos = BudgetItem::query()->where('title', 'Konsumsi')->sole();
        $this->addBudget($this->treasurer, ['title' => 'Nasi kotak gladi', 'parent_id' => $pos->id, 'quantity' => '50', 'unit' => 'porsi', 'unit_price' => 'Rp 25.000'])->assertCreated();
        $this->addBudget($this->treasurer, ['title' => 'Snack rapat', 'parent_id' => $pos->id, 'amount' => '500.000'])->assertCreated();

        return [$pos, BudgetItem::query()->where('title', 'Nasi kotak gladi')->sole(), BudgetItem::query()->where('title', 'Snack rapat')->sole()];
    }

    /**
     * @return array<string, mixed>
     */
    private function konsumsiLine(): array
    {
        return collect(app(FinanceReport::class)->build($this->event)['divisions'])->firstWhere('name', 'Seksi Konsumsi');
    }

    public function test_the_bendahara_builds_a_budget_per_division_split_into_rincian(): void
    {
        [$pos, $nasi] = $this->konsumsiBudget();

        $this->assertSame(1250000, $nasi->amount);
        $this->assertSame('50 porsi × Rp25.000', $nasi->calculationLabel());
        $this->assertSame($this->konsumsi->id, $nasi->division_id);

        $division = $this->konsumsiLine();
        $this->assertSame(2000000, $division['planned']);
        $this->assertSame([2000000, 250000, false], [$division['positions'][0]['planned'], $division['positions'][0]['unallocated'], $division['positions'][0]['over_allocated']]);
        $this->assertSame(['Nasi kotak gladi', 'Snack rapat'], collect($division['positions'][0]['rincian'])->pluck('item.title')->all());
        $this->assertSame(3, AuditLog::query()->where('action', 'budget-items.created')->count());
    }

    public function test_a_pos_is_the_ceiling_its_rincian_split_up(): void
    {
        [$pos, , $snack] = $this->konsumsiBudget();

        $this->actingAs($this->treasurer)->get(route('events.finance', $this->event))
            ->assertOk()
            ->assertSeeInOrder(['Konsumsi', 'Nasi kotak gladi', 'Snack rapat', 'Belum dirinci', '250.000']);

        // Rincian above the pos: the rincian count, with a warning.
        $this->actingAs($this->treasurer)->postJson(route('events.finance.budget.update', [$this->event, $snack]), ['title' => 'Snack rapat', 'amount' => '1.000.000'])->assertOk();
        $line = $this->konsumsiLine()['positions'][0];
        $this->assertSame([2250000, 0, true], [$line['planned'], $line['unallocated'], $line['over_allocated']]);
        $this->actingAs($this->treasurer)->get(route('events.finance', $this->event))->assertSee('melebihi nilai pos');

        // A pos without its own amount follows its rincian.
        $this->actingAs($this->treasurer)->postJson(route('events.finance.budget.update', [$this->event, $pos]), ['title' => 'Konsumsi', 'division_id' => $this->konsumsi->id, 'amount' => ''])->assertOk();
        $line = $this->konsumsiLine()['positions'][0];
        $this->assertSame([2250000, 0, false], [$line['planned'], $line['unallocated'], $line['over_allocated']]);
    }

    public function test_spending_counts_towards_its_rincian_and_pos_and_overspending_is_flagged(): void
    {
        [$pos, $nasi] = $this->konsumsiBudget();

        $this->record($this->treasurer, ['description' => 'Nasi kotak 52 porsi', 'amount' => '1.300.000', 'budget_item_id' => $nasi->id])->assertCreated();
        $this->record($this->treasurer, ['description' => 'Es batu', 'amount' => '200.000', 'division_id' => $this->konsumsi->id])->assertCreated();
        $this->record($this->treasurer, ['kind' => 'income', 'description' => 'Kas gereja tahap 1', 'amount' => '5.000.000', 'party' => 'Majelis'])->assertCreated();

        $report = app(FinanceReport::class)->build($this->event);
        $division = $this->konsumsiLine();
        $line = $division['positions'][0];

        $this->assertSame(['over', 1300000, -50000], [$line['rincian'][0]['status']['key'], $line['rincian'][0]['spent'], $line['rincian'][0]['remaining']]);
        $this->assertSame(['within', 1300000], [$line['status']['key'], $line['spent']]);
        $this->assertSame(['unused', 0], [$line['rincian'][1]['status']['key'], $line['rincian'][1]['spent']]);
        $this->assertSame([1500000, 200000], [$division['spent'], $division['unbudgeted']]);
        $this->assertSame(
            ['planned' => 2000000, 'spent' => 1500000, 'spent_in_budget' => 1300000, 'unbudgeted' => 200000, 'income' => 5000000, 'income_count' => 1, 'balance' => 3500000, 'percent' => 75, 'over_count' => 1],
            $report['totals'],
        );
        $this->assertSame($this->konsumsi->id, FinanceTransaction::query()->where('description', 'Nasi kotak 52 porsi')->sole()->division_id);
    }

    public function test_receipts_are_kept_and_every_member_sees_the_finances(): void
    {
        [, $nasi] = $this->konsumsiBudget();
        $this->record($this->treasurer, ['description' => 'Nasi kotak', 'amount' => '1.000.000', 'budget_item_id' => $nasi->id, 'files' => [UploadedFile::fake()->image('nota.jpg')]])->assertCreated();
        $transaction = FinanceTransaction::query()->sole();
        $receipt = $transaction->documents()->sole();

        $this->actingAs($this->member)->get(route('events.finance', $this->event))
            ->assertOk()
            ->assertSee('Nasi kotak gladi')
            ->assertSee('1.000.000')
            ->assertSee('nota')
            ->assertDontSee('data-budget-add', false)
            ->assertDontSee('data-transaction-add', false);
        $this->actingAs($this->member)->get(route('events.finance.transactions.receipt', [$this->event, $transaction, $receipt]).'?preview=1')->assertOk();
    }

    public function test_the_buku_kas_runs_a_balance_and_the_seksi_filter_shows_one_seksi(): void
    {
        $acara = $this->makeDivision($this->event, 'Seksi Acara');
        [, $nasi] = $this->konsumsiBudget();
        $this->record($this->treasurer, ['kind' => 'income', 'occurred_on' => '2026-11-01', 'description' => 'Kas gereja tahap 1', 'amount' => '5.000.000'])->assertCreated();
        $this->record($this->treasurer, ['occurred_on' => '2026-11-10', 'description' => 'Nasi kotak gladi', 'amount' => '1.300.000', 'budget_item_id' => $nasi->id])->assertCreated();
        $this->record($this->treasurer, ['occurred_on' => '2026-11-12', 'description' => 'Sewa kostum drama', 'amount' => '700.000', 'division_id' => $acara->id])->assertCreated();

        $page = $this->actingAs($this->member)->get(route('events.finance', $this->event))->assertOk();
        $page->assertSeeInOrder(['Kas gereja tahap 1', '5.000.000', '5.000.000', 'Nasi kotak gladi', '1.300.000', '3.700.000', 'Sewa kostum drama', '700.000', '3.000.000']);
        $page->assertSee('Saldo akhir')->assertSee('Rp3.000.000')->assertSee('Rekap per Seksi');

        $this->actingAs($this->member)->get(route('events.finance', [$this->event, 'seksi' => $this->konsumsi->id]))
            ->assertOk()
            ->assertSee('Anggaran Seksi Konsumsi')
            ->assertSee('Nasi kotak gladi')
            ->assertDontSee('Sewa kostum drama')
            ->assertDontSee('Kas gereja tahap 1')
            ->assertDontSee('Rekap per Seksi')
            ->assertSee('Melebihi anggaran');
    }

    public function test_a_long_buku_kas_opens_on_the_newest_page_and_carries_the_balance_over(): void
    {
        FinanceTransaction::factory()->create(['event_id' => $this->event->id, 'kind' => 'income', 'occurred_on' => '2026-10-01', 'description' => 'Kas gereja', 'amount' => 10000000]);
        foreach (range(1, 54) as $day) {
            FinanceTransaction::factory()->create([
                'event_id' => $this->event->id,
                'occurred_on' => CarbonImmutable::parse('2026-10-02')->addDays($day)->toDateString(),
                'description' => 'Belanja ke-'.$day,
                'amount' => 10000,
            ]);
        }

        $newest = $this->actingAs($this->member)->get(route('events.finance', $this->event))->assertOk();
        $newest->assertSee('Halaman 2 dari 2')
            ->assertSee('Saldo pindahan dari halaman sebelumnya')
            ->assertSeeInOrder(['Saldo pindahan dari halaman sebelumnya', '9.510.000', 'Belanja ke-50', '9.500.000'])
            ->assertSee('Belanja ke-54')
            ->assertDontSee('Belanja ke-48<', false)
            ->assertSee('Jumlah seluruh data (55 catatan)')
            ->assertSee('Rp9.460.000');

        $this->actingAs($this->member)->get(route('events.finance', [$this->event, 'halaman' => 1]))
            ->assertOk()
            ->assertSee('Halaman 1 dari 2')
            ->assertDontSee('Saldo pindahan')
            ->assertSee('Kas gereja')
            ->assertSee('Rp9.460.000');
    }

    public function test_the_core_team_keeps_the_money_and_others_only_read(): void
    {
        $supervisor = User::factory()->create();
        $this->seat($supervisor, $this->event, CommitteeRoleKind::Supervisor);

        $this->addBudget($this->chair, ['title' => 'Dekorasi', 'amount' => '1.000.000'])->assertCreated();
        $this->addBudget($supervisor, ['title' => 'Pengawasan', 'amount' => '1.000.000'])->assertForbidden();
        $this->record($this->member, ['amount' => '100.000'])->assertForbidden();
        $this->actingAs($supervisor)->get(route('events.finance', $this->event))->assertOk()->assertDontSee('data-transaction-add', false);

        $this->event->forceFill(['status' => 'completed'])->save();
        $this->addBudget($this->treasurer, ['title' => 'Konsumsi', 'amount' => '1.000.000'])->assertForbidden();

        $this->assertSame(['Dekorasi'], BudgetItem::query()->pluck('title')->all());
    }

    public function test_one_receipt_can_be_taken_off_and_the_other_stays(): void
    {
        $this->record($this->treasurer, ['amount' => '500.000', 'files' => [UploadedFile::fake()->image('nota-1.jpg'), UploadedFile::fake()->image('nota-2.jpg')]])->assertCreated();
        $transaction = FinanceTransaction::query()->sole();
        $receipts = $this->actingAs($this->treasurer)->getJson(route('events.finance.transactions.show', [$this->event, $transaction]))->json('data.receipts');
        $this->assertSame(['nota-1', 'nota-2'], collect($receipts)->pluck('title')->sort()->values()->all());
        $first = $transaction->documents()->where('title', 'nota-1')->sole();

        $this->actingAs($this->member)->postJson(route('events.finance.transactions.receipt.delete', [$this->event, $transaction, $first]))->assertForbidden();
        $this->actingAs($this->treasurer)->postJson(route('events.finance.transactions.receipt.delete', [$this->event, $transaction, $first]))->assertOk();

        $this->assertSame(['nota-2'], $transaction->documents()->pluck('title')->all());
        $this->assertSoftDeleted($first);
        $this->assertSame('nota-1', AuditLog::query()->where('action', 'finance.receipt-removed')->sole()->before['receipt']);
    }

    public function test_a_pos_with_spending_cannot_be_removed_until_the_spending_moves(): void
    {
        [$pos, $nasi] = $this->konsumsiBudget();
        $this->record($this->treasurer, ['amount' => '100.000', 'budget_item_id' => $nasi->id])->assertCreated();
        $transaction = FinanceTransaction::query()->sole();

        $this->actingAs($this->treasurer)->postJson(route('events.finance.budget.delete', [$this->event, $pos]))
            ->assertStatus(422)
            ->assertJsonPath('data', 'Pos ini sudah dipakai di 1 pengeluaran. Pindahkan pengeluaran tersebut ke pos lain terlebih dahulu.');

        $this->actingAs($this->treasurer)->postJson(route('events.finance.transactions.delete', [$this->event, $transaction]))->assertOk();
        $this->actingAs($this->treasurer)->postJson(route('events.finance.budget.delete', [$this->event, $pos]))->assertOk();

        $this->assertSame(0, BudgetItem::query()->count());
        $this->assertTrue(AuditLog::query()->where('action', 'finance.deleted')->exists());
        $this->assertTrue(AuditLog::query()->where('action', 'budget-items.deleted')->exists());
    }

    public function test_amounts_are_required_and_income_stays_income(): void
    {
        $this->addBudget($this->treasurer, ['title' => 'Dekorasi'])
            ->assertStatus(422)
            ->assertJsonPath('errors.amount.0', 'Isi nilai anggaran, atau jumlah dan harga satuannya.');
        $this->record($this->treasurer, ['amount' => '0'])
            ->assertStatus(422)
            ->assertJsonPath('errors.amount.0', 'Jumlah harus lebih dari nol.');

        $this->record($this->treasurer, ['kind' => 'income', 'amount' => '1.000.000'])->assertCreated();
        $income = FinanceTransaction::query()->sole();

        $this->actingAs($this->treasurer)->postJson(route('events.finance.transactions.update', [$this->event, $income]), [
            'kind' => 'expense', 'occurred_on' => '2026-12-01', 'description' => 'Belanja', 'amount' => '1.000.000',
        ])->assertStatus(422)->assertJsonPath('errors.kind.0', 'Pemasukan tidak bisa diubah menjadi pengeluaran, begitu pula sebaliknya.');
    }
}
