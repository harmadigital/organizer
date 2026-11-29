<?php

namespace App\Http\Requests\Finance;

use App\Enums\FinanceKind;
use App\Http\Requests\JsonFormRequest;
use App\Http\Requests\Work\UploadTaskDocumentRequest;
use App\Models\Event;
use App\Models\FinanceTransaction;
use App\Services\FinanceAuthority;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class SaveFinanceTransactionRequest extends JsonFormRequest
{
    public function authorize(FinanceAuthority $authority): bool
    {
        return $authority->canManage($this->user(), $this->event());
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'amount' => $this->filled('amount') ? $this->digitsOrNull((string) $this->input('amount')) : null,
        ]);
    }

    /**
     * @return array<string, array<int, ValidationRule|Closure|string>>
     */
    public function rules(): array
    {
        $event = $this->event();

        return [
            'kind' => ['required', Rule::enum(FinanceKind::class), function (string $attribute, mixed $value, Closure $fail): void {
                $transaction = $this->route('transaction');

                if ($transaction instanceof FinanceTransaction && $transaction->kind->value !== $value) {
                    $fail('Pemasukan tidak bisa diubah menjadi pengeluaran, begitu pula sebaliknya.');
                }
            }],
            'occurred_on' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:200'],
            'amount' => ['required', 'integer', 'min:1', 'max:'.SaveBudgetItemRequest::MAX_AMOUNT],
            'budget_item_id' => ['nullable', 'integer', Rule::exists('budget_items', 'id')->where('event_id', $event->getKey())],
            'division_id' => ['nullable', 'integer', Rule::exists('divisions', 'id')->where('event_id', $event->getKey())],
            'party' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'files' => ['nullable', 'array', 'max:'.UploadTaskDocumentRequest::MAX_FILES],
            'files.*' => ['file', 'mimes:'.implode(',', UploadTaskDocumentRequest::ALLOWED_EXTENSIONS), 'max:'.UploadTaskDocumentRequest::MAX_KILOBYTES],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.min' => 'Jumlah harus lebih dari nol.',
            'files.max' => 'Maksimal '.UploadTaskDocumentRequest::MAX_FILES.' file sekali unggah.',
            'files.*.mimes' => 'Nota harus berupa foto (JPG/PNG/WEBP), PDF, atau dokumen Office.',
            'files.*.max' => 'Ukuran setiap file paling besar 10 MB.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'occurred_on' => 'tanggal',
            'description' => 'uraian',
            'amount' => 'jumlah',
            'budget_item_id' => 'pos anggaran',
            'division_id' => 'seksi',
            'party' => 'pihak',
            'notes' => 'catatan',
        ];
    }

    public function kind(): FinanceKind
    {
        return FinanceKind::from($this->validated('kind'));
    }

    /**
     * @return array{occurred_on: string, description: string, amount: int, party: ?string, notes: ?string}
     */
    public function transactionAttributes(): array
    {
        return [
            'occurred_on' => $this->validated('occurred_on'),
            'description' => $this->validated('description'),
            'amount' => (int) $this->validated('amount'),
            'party' => $this->validated('party'),
            'notes' => $this->validated('notes'),
        ];
    }

    /**
     * "Rp 1.250.000" becomes "1250000"; "0" stays "0" so it is refused as zero, not as empty.
     */
    private function digitsOrNull(string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', $value);

        return $digits === '' ? null : $digits;
    }

    private function event(): Event
    {
        return $this->route('event');
    }
}
