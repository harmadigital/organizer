<?php

namespace App\Actions\Finance;

use App\Models\BudgetItem;
use App\Models\FinanceTransaction;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteBudgetItem
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * Remove a pos (with its rincian) or a rincian, as long as no expense was booked on it.
     *
     * @throws ValidationException
     */
    public function handle(BudgetItem $item, User $actor): void
    {
        $itemIds = [$item->getKey(), ...$item->children()->pluck('id')->all()];
        $used = FinanceTransaction::query()->whereIn('budget_item_id', $itemIds)->count();

        if ($used > 0) {
            throw ValidationException::withMessages([
                'budget_item' => 'Pos ini sudah dipakai di '.$used.' pengeluaran. Pindahkan pengeluaran tersebut ke pos lain terlebih dahulu.',
            ]);
        }

        DB::transaction(function () use ($item, $actor): void {
            $this->audit->record(
                action: 'budget-items.deleted',
                auditable: $item,
                before: [...$item->only(['title', 'division_id', 'parent_id', 'amount']), 'rincian' => $item->children()->pluck('title')->all()],
                eventId: $item->event_id,
                organizationId: $item->event->organization_id,
                actor: $actor,
            );

            $item->delete();
        });
    }
}
