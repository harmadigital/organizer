<?php

namespace App\Actions\Finance;

use App\Models\FinanceTransaction;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class DeleteFinanceTransaction
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * Remove a transaction; its receipts are moved to the document trash with it. The audit log
     * keeps what it was.
     */
    public function handle(FinanceTransaction $transaction, User $actor): void
    {
        DB::transaction(function () use ($transaction, $actor): void {
            $this->audit->record(
                action: 'finance.deleted',
                auditable: $transaction,
                before: [
                    'kind' => $transaction->kind->value,
                    ...$transaction->only(['occurred_on', 'description', 'amount', 'budget_item_id', 'division_id', 'party']),
                ],
                eventId: $transaction->event_id,
                organizationId: $transaction->event->organization_id,
                actor: $actor,
            );

            $documents = $transaction->documents()->get();
            $transaction->documents()->detach();
            $documents->each->delete();
            $transaction->delete();
        });
    }
}
