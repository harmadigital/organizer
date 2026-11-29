<?php

namespace App\Http\Requests\Closeout;

use App\Http\Requests\JsonFormRequest;
use App\Models\Event;
use App\Rules\UploadSize;
use App\Services\CloseoutAuthority;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

class SaveSessionReportRequest extends JsonFormRequest
{
    public function authorize(CloseoutAuthority $authority): bool
    {
        return $authority->canWriteGlobal($this->user(), $this->event());
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'attendance' => $this->filled('attendance') ? $this->digitsOrNull((string) $this->input('attendance')) : null,
        ]);
    }

    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'attendance' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'summary' => ['required', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'files' => ['nullable', 'array', 'max:'.SaveDivisionReportRequest::MAX_PHOTOS],
            'files.*' => ['file', 'mimes:jpg,jpeg,png,webp', new UploadSize],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'summary.required' => 'Ceritakan singkat bagaimana acara ini berjalan.',
            'attendance.integer' => 'Isi jumlah yang hadir dengan angka.',
            'files.max' => 'Maksimal '.SaveDivisionReportRequest::MAX_PHOTOS.' foto sekali simpan.',
            'files.*.mimes' => 'Hanya foto (JPG, PNG, atau WEBP) yang bisa dilampirkan.',
        ];
    }

    /**
     * @return array{attendance: ?int, summary: string, notes: ?string}
     */
    public function reportAttributes(): array
    {
        return [
            'attendance' => $this->validated('attendance') === null ? null : (int) $this->validated('attendance'),
            'summary' => (string) $this->validated('summary'),
            'notes' => $this->validated('notes'),
        ];
    }

    /**
     * @return list<UploadedFile>
     */
    public function photos(): array
    {
        return array_values($this->file('files') ?? []);
    }

    private function event(): Event
    {
        return $this->route('event');
    }

    /**
     * "1.200 orang" becomes "1200"; "0" stays "0".
     */
    private function digitsOrNull(string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', $value);

        return $digits === '' ? null : $digits;
    }
}
