<?php

namespace App\Actions\Finance;

use App\Models\Document;
use App\Models\FinanceTransaction;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class RemoveFinanceReceipt
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * Take one receipt off a transaction; the document goes to the trash and the audit log keeps
     * which file it was.
     */
    public function handle(FinanceTransaction $transaction, Document $receipt, User $actor): void
    {
        DB::transaction(function () use ($transaction, $receipt, $actor): void {
            $this->audit->record(
                action: 'finance.receipt-removed',
                auditable: $transaction,
                before: ['receipt' => $receipt->title, 'document_id' => $receipt->getKey()],
                eventId: $transaction->event_id,
                organizationId: $transaction->event->organization_id,
                actor: $actor,
            );

            $transaction->documents()->detach($receipt->getKey());
            $receipt->delete();
        });
    }
}
