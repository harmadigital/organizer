<?php

namespace App\Services;

use App\Enums\FinanceKind;
use App\Models\BudgetItem;
use App\Models\Division;
use App\Models\Event;
use App\Models\FinanceTransaction;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Anggaran against realisasi and the buku kas: the only place budget and money are added up,
 * for the Keuangan tab and Laporan Kondisi.
 *
 * A pos is the ceiling of its budget and its rincian split it up: the pos is worth its own
 * amount, or the sum of its rincian when that is higher (shown as a warning) or when the pos has
 * no amount of its own. What the rincian do not cover is "belum dirinci". An expense on a
 * rincian also counts for its pos. Expenses without a budget item are "di luar anggaran". All amounts are whole rupiah.
 */
class FinanceReport
{
    public const CORE_TEAM = 'Pengurus Inti';

    /**
     * Rows per page of the buku kas.
     */
    public const CASHBOOK_PAGE_SIZE = 50;

    /**
     * Budget against spending per division, pos and rincian. Spending is added up in the
     * database, so the number of transactions does not slow the page down.
     *
     * @return array{
     *     totals: array{planned: int, spent: int, spent_in_budget: int, unbudgeted: int, income: int, income_count: int, balance: int, percent: ?int, over_count: int},
     *     divisions: list<array<string, mixed>>
     * }
     */
    public function build(Event $event): array
    {
        $items = $event->budgetItems()->orderBy('sort_order')->orderBy('id')->get();
        $expenses = fn () => $event->transactions()->where('kind', FinanceKind::Expense);
        $spentOn = $expenses()->whereNotNull('budget_item_id')->groupBy('budget_item_id')
            ->selectRaw('budget_item_id, sum(amount) as total')->pluck('total', 'budget_item_id')->map(fn ($total): int => (int) $total);
        $unbudgetedBy = $expenses()->whereNull('budget_item_id')->groupBy('division_id')
            ->selectRaw('division_id, sum(amount) as total')->get()
            ->mapWithKeys(fn (object $row): array => [$row->division_id ?? 'none' => (int) $row->total]);

        $positions = $items->whereNull('parent_id')->map(function (BudgetItem $pos) use ($items, $spentOn): array {
            $rincian = $items->where('parent_id', $pos->id)->values()->map(fn (BudgetItem $item): array => $this->line($item, $item->amount, $spentOn[$item->id] ?? 0));
            $allocated = (int) $rincian->sum('planned');
            $planned = $rincian->isEmpty() ? $pos->amount : max($pos->amount, $allocated);
            $spent = ($spentOn[$pos->id] ?? 0) + (int) $rincian->sum('spent');

            return [
                ...$this->line($pos, $planned, $spent),
                'rincian' => $rincian->all(),
                'division_id' => $pos->division_id,
                'unallocated' => $rincian->isEmpty() ? 0 : max(0, $pos->amount - $allocated),
                'over_allocated' => $rincian->isNotEmpty() && $pos->amount > 0 && $allocated > $pos->amount,
            ];
        })->values();

        $divisions = collect([['id' => null, 'name' => self::CORE_TEAM]])
            ->merge($event->divisions()->orderBy('sort_order')->orderBy('name')->get(['id', 'name'])->map(fn (Division $division): array => ['id' => $division->id, 'name' => $division->name]))
            ->map(function (array $division) use ($positions, $unbudgetedBy): array {
                $own = $positions->where('division_id', $division['id'])->values();
                $unbudgeted = $unbudgetedBy[$division['id'] ?? 'none'] ?? 0;
                $planned = (int) $own->sum('planned');
                $spent = (int) $own->sum('spent') + $unbudgeted;

                return [
                    ...$division,
                    'positions' => $own->all(),
                    'planned' => $planned,
                    'spent' => $spent,
                    'unbudgeted' => $unbudgeted,
                    'remaining' => $planned - $spent,
                    'percent' => $planned > 0 ? (int) floor($spent * 100 / $planned) : null,
                    'status' => $this->status($planned, $spent),
                ];
            })
            ->values();

        $planned = (int) $positions->sum('planned');
        $spent = (int) $expenses()->sum('amount');
        $unbudgeted = (int) $unbudgetedBy->sum();
        $incomes = $event->transactions()->where('kind', FinanceKind::Income);
        $income = (int) (clone $incomes)->sum('amount');

        return [
            'totals' => [
                'planned' => $planned,
                'spent' => $spent,
                'spent_in_budget' => $spent - $unbudgeted,
                'unbudgeted' => $unbudgeted,
                'income' => $income,
                'income_count' => (clone $incomes)->count(),
                'balance' => $income - $spent,
                'percent' => $planned > 0 ? (int) floor($spent * 100 / $planned) : null,
                'over_count' => $positions->filter(fn (array $pos): bool => $pos['status']['key'] === 'over')->count()
                    + $positions->flatMap(fn (array $pos): array => $pos['rincian'])->filter(fn (array $line): bool => $line['status']['key'] === 'over')->count(),
            ],
            'divisions' => $divisions->all(),
        ];
    }

    /**
     * One page of the buku kas, oldest first, with the balance carried over from earlier pages
     * and the totals of every entry, all worked out in the database.
     *
     * Without a division every entry counts (income +, expense −). With a division (null for
     * Pengurus Inti) only that division's expenses are listed and the running figure is the
     * amount spent so far.
     *
     * Without a page number the last page opens, where the newest entries are.
     *
     * @return array{page: LengthAwarePaginator<int, FinanceTransaction>, opening: int, debit: int, credit: int}
     */
    public function cashbook(Event $event, bool $filtered, ?int $divisionId, ?int $pageNumber = null, int $perPage = self::CASHBOOK_PAGE_SIZE): array
    {
        $entries = function () use ($event, $filtered, $divisionId): HasMany {
            $query = $event->transactions();

            if ($filtered) {
                $query->where('kind', FinanceKind::Expense)->when(
                    $divisionId === null,
                    fn ($inner) => $inner->whereNull('division_id'),
                    fn ($inner) => $inner->where('division_id', $divisionId),
                );
            }

            return $query;
        };
        $signed = $filtered ? 'amount' : "case when kind = 'income' then amount else -amount end";

        $pageNumber ??= max(1, (int) ceil($entries()->count() / $perPage));

        $page = $entries()
            ->with(['budgetItem:id,title', 'division:id,name', 'documents.latestVersion'])
            ->orderBy('occurred_on')
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'halaman', $pageNumber)
            ->withQueryString()
            ->fragment('buku-kas');

        $first = $page->first();
        $opening = $first === null ? 0 : (int) $entries()
            ->where(fn ($query) => $query
                ->where('occurred_on', '<', $first->occurred_on->toDateString())
                ->orWhere(fn ($sameDay) => $sameDay->whereDate('occurred_on', $first->occurred_on->toDateString())->where('id', '<', $first->id)))
            ->sum(DB::raw($signed));

        return [
            'page' => $page,
            'opening' => $opening,
            'debit' => $filtered ? 0 : (int) $entries()->where('kind', FinanceKind::Income)->sum('amount'),
            'credit' => (int) $entries()->where('kind', FinanceKind::Expense)->sum('amount'),
        ];
    }

    /**
     * "Rp1.250.000"
     */
    public static function rupiah(int $amount): string
    {
        return ($amount < 0 ? '-' : '').'Rp'.number_format(abs($amount), 0, ',', '.');
    }

    /**
     * @return array<string, mixed>
     */
    private function line(BudgetItem $item, int $planned, int $spent): array
    {
        return [
            'item' => $item,
            'planned' => $planned,
            'spent' => $spent,
            'remaining' => $planned - $spent,
            'percent' => $planned > 0 ? (int) floor($spent * 100 / $planned) : null,
            'status' => $this->status($planned, $spent),
        ];
    }

    /**
     * @return array{key: string, label: string, tone: string}
     */
    private function status(int $planned, int $spent): array
    {
        return match (true) {
            $spent > $planned => ['key' => 'over', 'label' => 'Melebihi anggaran', 'tone' => 'danger'],
            $spent === 0 => ['key' => 'unused', 'label' => 'Belum terpakai', 'tone' => 'secondary'],
            $spent === $planned => ['key' => 'exact', 'label' => 'Sesuai anggaran', 'tone' => 'success'],
            default => ['key' => 'within', 'label' => 'Dalam anggaran', 'tone' => 'primary'],
        };
    }
}
