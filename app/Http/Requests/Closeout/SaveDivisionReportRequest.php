<?php

namespace App\Http\Requests\Closeout;

use App\Http\Requests\JsonFormRequest;
use App\Models\Division;
use App\Rules\UploadSize;
use App\Services\CloseoutAuthority;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

class SaveDivisionReportRequest extends JsonFormRequest
{
    public const MAX_PHOTOS = 10;

    public function authorize(CloseoutAuthority $authority): bool
    {
        return $authority->canWrite($this->user(), $this->division());
    }

    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'summary' => ['required', 'string', 'max:5000'],
            'obstacles' => ['nullable', 'string', 'max:5000'],
            'recommendations' => ['nullable', 'string', 'max:5000'],
            'files' => ['nullable', 'array', 'max:'.self::MAX_PHOTOS],
            'files.*' => ['file', 'mimes:jpg,jpeg,png,webp', new UploadSize],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'summary.required' => 'Tuliskan apa saja yang sudah dikerjakan seksi ini.',
            'files.max' => 'Maksimal '.self::MAX_PHOTOS.' foto sekali simpan.',
            'files.*.mimes' => 'Hanya foto (JPG, PNG, atau WEBP) yang bisa dilampirkan.',
        ];
    }

    /**
     * @return array{summary: string, obstacles: ?string, recommendations: ?string}
     */
    public function reportAttributes(): array
    {
        return [
            'summary' => (string) $this->validated('summary'),
            'obstacles' => $this->validated('obstacles'),
            'recommendations' => $this->validated('recommendations'),
        ];
    }

    /**
     * @return list<UploadedFile>
     */
    public function photos(): array
    {
        return array_values($this->file('files') ?? []);
    }

    private function division(): Division
    {
        return $this->route('division');
    }
}
