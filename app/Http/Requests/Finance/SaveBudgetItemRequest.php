<?php

namespace App\Http\Requests\Finance;

use App\Http\Requests\JsonFormRequest;
use App\Models\Event;
use App\Services\FinanceAuthority;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class SaveBudgetItemRequest extends JsonFormRequest
{
    public const MAX_AMOUNT = 999999999999;

    public function authorize(FinanceAuthority $authority): bool
    {
        return $authority->canManage($this->user(), $this->event());
    }

    /**
     * "1.250.000" and "Rp 1.250.000" become 1250000; "1,5" becomes 1.5.
     */
    protected function prepareForValidation(): void
    {
        $digitsOnly = function (string $field): ?string {
            $digits = preg_replace('/\D+/', '', (string) $this->input($field, ''));

            return $digits === '' ? null : $digits;
        };

        $this->merge([
            'amount' => $digitsOnly('amount'),
            'unit_price' => $digitsOnly('unit_price'),
            'quantity' => $this->filled('quantity') ? str_replace(['.', ','], ['', '.'], (string) $this->input('quantity')) : null,
        ]);
    }

    /**
     * @return array<string, array<int, ValidationRule|Closure|string>>
     */
    public function rules(): array
    {
        $event = $this->event();

        return [
            'title' => ['required', 'string', 'max:200'],
            'parent_id' => ['nullable', 'integer', Rule::exists('budget_items', 'id')->where('event_id', $event->getKey())->whereNull('parent_id')],
            'division_id' => ['nullable', 'integer', Rule::exists('divisions', 'id')->where('event_id', $event->getKey())],
            'quantity' => ['nullable', 'numeric', 'min:0', 'max:9999999', 'required_with:unit_price'],
            'unit' => ['nullable', 'string', 'max:30'],
            'unit_price' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT, 'required_with:quantity'],
            'amount' => [
                Rule::requiredIf(fn (): bool => (blank($this->input('quantity')) || blank($this->input('unit_price'))) && ! $this->hasRincian()),
                'nullable',
                'integer',
                'min:0',
                'max:'.self::MAX_AMOUNT,
            ],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.required' => 'Isi nilai anggaran, atau jumlah dan harga satuannya.',
            'quantity.required_with' => 'Isi jumlahnya bila harga satuan diisi.',
            'unit_price.required_with' => 'Isi harga satuannya bila jumlah diisi.',
            'parent_id.exists' => 'Rincian hanya bisa dibuat di bawah pos anggaran.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => 'nama pos',
            'division_id' => 'seksi',
            'quantity' => 'jumlah',
            'unit' => 'satuan',
            'unit_price' => 'harga satuan',
            'amount' => 'nilai anggaran',
            'notes' => 'catatan',
        ];
    }

    /**
     * @return array{title: string, quantity: ?string, unit: ?string, unit_price: ?int, amount: ?int, notes: ?string}
     */
    public function itemAttributes(): array
    {
        $validated = $this->validated();

        return [
            'title' => $validated['title'],
            'quantity' => $validated['quantity'] ?? null,
            'unit' => $validated['unit'] ?? null,
            'unit_price' => isset($validated['unit_price']) ? (int) $validated['unit_price'] : null,
            'amount' => isset($validated['amount']) ? (int) $validated['amount'] : null,
            'notes' => $validated['notes'] ?? null,
        ];
    }

    /**
     * A pos with rincian may leave its own amount empty: it then follows the sum of its rincian.
     */
    private function hasRincian(): bool
    {
        $item = $this->route('budgetItem');

        return $item !== null && $item->children()->exists();
    }

    private function event(): Event
    {
        return $this->route('event');
    }
}
