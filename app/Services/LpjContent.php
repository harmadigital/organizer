<?php

namespace App\Services;

use App\Enums\FinanceKind;
use App\Models\Event;
use App\Models\FinanceTransaction;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * What the LPJ (laporan pertanggungjawaban) says, shared by the PDF (LpjPdf) and the Word file
 * (LpjDocx): everything on the Penutupan tab (CloseoutReport), the buku kas with a running
 * balance, and the report photos as small JPEGs.
 */
class LpjContent
{
    /**
     * Photos per report printed in the LPJ.
     */
    public const PHOTOS_PER_REPORT = 6;

    /**
     * Longest side of a printed photo, to keep the file small.
     */
    private const PHOTO_SIDE = 900;

    public function __construct(private CloseoutReport $closeout) {}

    /**
     * @return array{closeout: array<string, mixed>, cashbook: list<array<string, mixed>>, photos: array{sessions: array<int, list<string>>, divisions: array<int, list<string>>}}
     */
    public function build(User $viewer, Event $event): array
    {
        $closeout = $this->closeout->build($viewer, $event);

        return [
            'closeout' => $closeout,
            'cashbook' => $this->cashbook($event),
            'photos' => [
                'sessions' => collect($closeout['acara'])->mapWithKeys(fn (array $row): array => [$row['id'] => $this->photosOf($row['report']['photos'] ?? [])])->all(),
                'divisions' => collect($closeout['reports'])->mapWithKeys(fn (array $row): array => [$row['id'] => $this->photosOf($row['report']['photos'] ?? [])])->all(),
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function cashbook(Event $event): array
    {
        $balance = 0;

        return $event->transactions()
            ->with(['division:id,name', 'budgetItem:id,title'])
            ->withCount('documents')
            ->orderBy('occurred_on')
            ->orderBy('id')
            ->get()
            ->map(function (FinanceTransaction $entry) use (&$balance): array {
                $isIncome = $entry->kind === FinanceKind::Income;
                $balance += $isIncome ? $entry->amount : -$entry->amount;

                return [
                    'date' => $entry->occurred_on->locale('id')->translatedFormat('j M Y'),
                    'description' => $entry->description,
                    'where' => $isIncome ? ($entry->party ?? 'Dana masuk') : collect([$entry->division?->name ?? FinanceReport::CORE_TEAM, $entry->budgetItem?->title])->filter()->join(' · '),
                    'debit' => $isIncome ? FinanceReport::rupiah($entry->amount) : '',
                    'credit' => $isIncome ? '' : FinanceReport::rupiah($entry->amount),
                    'balance' => FinanceReport::rupiah($balance),
                    'receipts' => $entry->documents_count,
                ];
            })
            ->all();
    }

    /**
     * @param  list<array{path: ?string}>  $photos
     * @return list<string> JPEG bytes
     */
    private function photosOf(array $photos): array
    {
        return collect($photos)
            ->take(self::PHOTOS_PER_REPORT)
            ->map(fn (array $photo): ?string => $this->smallJpeg($photo['path'] ?? null))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * A small JPEG of a stored photo, with see-through parts (PNG, WebP) on white.
     */
    private function smallJpeg(?string $path): ?string
    {
        if ($path === null || ! Storage::disk(DocumentStorage::DISK)->exists($path)) {
            return null;
        }

        $image = @imagecreatefromstring((string) Storage::disk(DocumentStorage::DISK)->get($path));

        if ($image === false) {
            return null;
        }

        $ratio = min(1, self::PHOTO_SIDE / max(imagesx($image), imagesy($image)));
        $width = max(1, (int) round(imagesx($image) * $ratio));
        $height = max(1, (int) round(imagesy($image) * $ratio));
        $flat = imagecreatetruecolor($width, $height);
        imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
        imagecopyresampled($flat, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
        imagedestroy($image);

        ob_start();
        imagejpeg($flat, null, 70);
        $jpeg = (string) ob_get_clean();
        imagedestroy($flat);

        return $jpeg;
    }
}
