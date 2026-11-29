<?php

namespace App\Models;

use App\Enums\FinanceKind;
use App\Models\Concerns\RecordsEditors;
use Database\Factories\FinanceTransactionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * Money that came in (pemasukan) or went out (pengeluaran), recorded by the Bendahara. An
 * expense with a budget item counts towards that pos or rincian; without one it is "di luar
 * anggaran". Saved only through SaveFinanceTransaction, removed through DeleteFinanceTransaction.
 */
class FinanceTransaction extends Model
{
    /** @use HasFactory<FinanceTransactionFactory> */
    use HasFactory;

    use RecordsEditors;

    /**
     * Receipts are linked documents with this purpose.
     */
    public const RECEIPT = 'receipt';

    /**
     * The attributes that are mass assignable. The event, kind, budget item and division are set by SaveFinanceTransaction.
     *
     * @var array<int, string>
     */
    protected $fillable = ['occurred_on', 'description', 'amount', 'party', 'notes'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => FinanceKind::class,
            'occurred_on' => 'date',
            'amount' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<BudgetItem, $this>
     */
    public function budgetItem(): BelongsTo
    {
        return $this->belongsTo(BudgetItem::class);
    }

    /**
     * @return BelongsTo<Division, $this>
     */
    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    /**
     * Receipts (nota, kuitansi, bukti transfer). Route parameter {document} under a transaction
     * resolves through this relation.
     *
     * @return MorphToMany<Document, $this>
     */
    public function documents(): MorphToMany
    {
        return $this->morphToMany(Document::class, 'linkable', 'document_links')->withPivot(['purpose', 'linked_by'])->withTimestamps();
    }
}
