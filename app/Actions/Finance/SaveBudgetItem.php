<?php

namespace App\Actions\Finance;

use App\Models\BudgetItem;
use App\Models\Event;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveBudgetItem
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * Save a pos anggaran (no parent; division null = Pengurus Inti) or a rincian of a pos
     * (one level deep; it takes the division of its pos). With both a quantity and a unit price
     * the amount is their product. Moving a pos to another division moves its rincian along.
     *
     * @param  array{title: string, quantity: ?string, unit: ?string, unit_price: ?int, amount: ?int, notes: ?string}  $attributes
     *
     * @throws ValidationException
     */
    public function handle(Event $event, BudgetItem $item, array $attributes, ?int $divisionId, ?int $parentId, User $actor): BudgetItem
    {
        return DB::transaction(function () use ($event, $item, $attributes, $divisionId, $parentId, $actor): BudgetItem {
            $isNew = ! $item->exists;
            $parent = $parentId === null ? null : $event->budgetItems()->findOrFail($parentId);

            if ($parent !== null && ($parent->parent_id !== null || $parent->is($item) || ($item->exists && $item->children()->exists()))) {
                throw ValidationException::withMessages(['parent_id' => 'Rincian hanya bisa dibuat di bawah pos anggaran, satu tingkat.']);
            }

            $quantity = filled($attributes['quantity'] ?? null) ? (float) $attributes['quantity'] : null;
            $unitPrice = $attributes['unit_price'] ?? null;

            $item->event_id = $event->getKey();
            $item->parent_id = $parent?->getKey();
            $item->division_id = $parent?->division_id ?? $divisionId;
            $item->created_by ??= $actor->getKey();
            $item->updated_by = $actor->getKey();
            $item->fill([
                'title' => trim($attributes['title']),
                'quantity' => $quantity,
                'unit' => filled($attributes['unit'] ?? null) ? trim($attributes['unit']) : null,
                'unit_price' => $unitPrice,
                'amount' => $quantity !== null && $unitPrice !== null ? (int) round($quantity * $unitPrice) : (int) ($attributes['amount'] ?? 0),
                'notes' => filled($attributes['notes'] ?? null) ? trim($attributes['notes']) : null,
            ]);

            if ($isNew) {
                $item->sort_order = (int) $event->budgetItems()->where('parent_id', $item->parent_id)->max('sort_order') + 1;
            }

            $changed = $item->getDirty();
            $before = $isNew ? [] : Arr::only($item->getRawOriginal(), array_keys($changed));
            $item->save();

            if (! $isNew && array_key_exists('division_id', $changed)) {
                $item->children()->update(['division_id' => $item->division_id]);
            }

            if ($isNew || $changed !== []) {
                $this->audit->record(
                    action: 'budget-items.'.($isNew ? 'created' : 'updated'),
                    auditable: $item,
                    before: $before,
                    after: Arr::except($changed, ['updated_at', 'created_at', 'updated_by', 'created_by']),
                    eventId: $event->getKey(),
                    organizationId: $event->organization_id,
                    actor: $actor,
                );
            }

            return $item;
        });
    }
}
