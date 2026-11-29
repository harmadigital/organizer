<?php

namespace App\Rules;

use App\Services\PhotoCompressor;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Size limit of one uploaded file. Documents may be at most 5 MB. Photos may be larger when
 * uploaded, because they are compressed before they are stored (PhotoCompressor).
 */
class UploadSize implements ValidationRule
{
    public const DOCUMENT_KILOBYTES = 5120;

    public const PHOTO_KILOBYTES = 10240;

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            return;
        }

        $isPhoto = PhotoCompressor::isPhoto($value);
        $limit = $isPhoto ? self::PHOTO_KILOBYTES : self::DOCUMENT_KILOBYTES;

        if ($value->getSize() > $limit * 1024) {
            $fail($isPhoto
                ? 'Foto "'.$value->getClientOriginalName().'" lebih dari '.intdiv(self::PHOTO_KILOBYTES, 1024).' MB.'
                : 'Dokumen "'.$value->getClientOriginalName().'" lebih dari '.intdiv(self::DOCUMENT_KILOBYTES, 1024).' MB. Kecilkan dulu atau bagi menjadi beberapa file.');
        }
    }

    /**
     * The limits in words, for the help text under upload fields.
     */
    public static function hint(): string
    {
        return 'Foto maksimal '.intdiv(self::PHOTO_KILOBYTES, 1024).' MB (otomatis dikompres), dokumen maksimal '.intdiv(self::DOCUMENT_KILOBYTES, 1024).' MB';
    }
}
