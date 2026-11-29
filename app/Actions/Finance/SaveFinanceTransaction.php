<?php

namespace App\Actions\Finance;

use App\Enums\FinanceKind;
use App\Models\Document;
use App\Models\Event;
use App\Models\FinanceTransaction;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DocumentStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

class SaveFinanceTransaction
{
    public function __construct(
        private AuditLogger $audit,
        private DocumentStorage $storage,
    ) {}

    /**
     * Record or change income or an expense, with receipts. An expense on a pos or rincian
     * takes its division; an expense outside the budget keeps the division chosen (or none).
     * Income has neither.
     *
     * @param  array{occurred_on: string, description: string, amount: int, party: ?string, notes: ?string}  $attributes
     * @param  list<UploadedFile>  $receipts
     */
    public function handle(Event $event, FinanceTransaction $transaction, FinanceKind $kind, array $attributes, ?int $budgetItemId, ?int $divisionId, array $receipts, User $actor): FinanceTransaction
    {
        $paths = array_map(fn (UploadedFile $file): string => $this->storage->put($event, $file), $receipts);

        try {
            return DB::transaction(function () use ($event, $transaction, $kind, $attributes, $budgetItemId, $divisionId, $receipts, $paths, $actor): FinanceTransaction {
                $isNew = ! $transaction->exists;
                $budgetItem = $kind === FinanceKind::Expense && $budgetItemId !== null ? $event->budgetItems()->findOrFail($budgetItemId) : null;

                $transaction->event_id = $event->getKey();
                $transaction->kind = $kind;
                $transaction->budget_item_id = $budgetItem?->getKey();
                $transaction->division_id = $kind === FinanceKind::Income ? null : ($budgetItem !== null ? $budgetItem->division_id : $divisionId);
                $transaction->created_by ??= $actor->getKey();
                $transaction->updated_by = $actor->getKey();
                $transaction->fill([
                    'occurred_on' => $attributes['occurred_on'],
                    'description' => trim($attributes['description']),
                    'amount' => $attributes['amount'],
                    'party' => filled($attributes['party'] ?? null) ? trim($attributes['party']) : null,
                    'notes' => filled($attributes['notes'] ?? null) ? trim($attributes['notes']) : null,
                ]);

                $changed = $transaction->getDirty();
                $before = $isNew ? [] : Arr::only($transaction->getRawOriginal(), array_keys($changed));
                $transaction->save();

                $receiptNames = [];

                foreach ($receipts as $index => $file) {
                    $document = Document::create([
                        'organization_id' => $event->organization_id,
                        'event_id' => $event->getKey(),
                        'title' => $this->storage->defaultTitle($file),
                        'category' => 'finance',
                        'owner_user_id' => $actor->getKey(),
                    ]);
                    $this->storage->recordVersion($document, $file, $paths[$index], $actor);
                    $transaction->documents()->attach($document->getKey(), ['purpose' => FinanceTransaction::RECEIPT, 'linked_by' => $actor->getKey()]);
                    $receiptNames[] = $file->getClientOriginalName();
                }

                if ($isNew || $changed !== [] || $receiptNames !== []) {
                    $this->audit->record(
                        action: 'finance.'.($isNew ? 'created' : 'updated'),
                        auditable: $transaction,
                        before: $before,
                        after: [...Arr::except($changed, ['updated_at', 'created_at', 'updated_by', 'created_by']), ...($receiptNames === [] ? [] : ['receipts' => $receiptNames])],
                        eventId: $event->getKey(),
                        organizationId: $event->organization_id,
                        actor: $actor,
                    );
                }

                return $transaction;
            });
        } catch (Throwable $exception) {
            $this->storage->forget($paths);

            throw $exception;
        }
    }
}
