<?php

namespace App\Models;

use App\Models\Concerns\RecordsEditors;
use Database\Factories\BudgetItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A pos anggaran of one division (null = Pengurus Inti), or a rincian of a pos (parent_id).
 * Saved only through SaveBudgetItem and removed through DeleteBudgetItem.
 *
 * The amount of a rincian, or of a pos without rincian, is quantity × unit_price when both
 * are given, otherwise the amount typed. A pos with rincian is worth the sum of its rincian
 * (FinanceReport adds them up).
 */
class BudgetItem extends Model
{
    /** @use HasFactory<BudgetItemFactory> */
    use HasFactory;

    use RecordsEditors;

    /**
     * The attributes that are mass assignable. The event, division and parent are set by SaveBudgetItem.
     *
     * @var array<int, string>
     */
    protected $fillable = ['title', 'quantity', 'unit', 'unit_price', 'amount', 'notes', 'sort_order'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'unit_price' => 'integer',
            'amount' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function isRincian(): bool
    {
        return $this->parent_id !== null;
    }

    /**
     * "50 porsi × Rp25.000", or null when the amount was typed directly.
     */
    public function calculationLabel(): ?string
    {
        if ($this->quantity === null || $this->unit_price === null) {
            return null;
        }

        $quantity = rtrim(rtrim(number_format((float) $this->quantity, 2, ',', '.'), '0'), ',');

        return trim($quantity.' '.$this->unit).' × Rp'.number_format($this->unit_price, 0, ',', '.');
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<Division, $this>
     */
    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<FinanceTransaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(FinanceTransaction::class);
    }
}
