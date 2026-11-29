<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Event;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores uploaded files of an event on the private disk and records them as document versions.
 * Photos are compressed first (PhotoCompressor), so the version records what was stored.
 */
class DocumentStorage
{
    /**
     * Private disk: files are only ever served through an authorized download route.
     */
    public const DISK = 'local';

    public function __construct(private PhotoCompressor $photos) {}

    /**
     * Put the file under events/{event}/documents with a random name. The caller must delete
     * the returned path if the surrounding transaction fails.
     */
    public function put(Event $event, UploadedFile $file): string
    {
        $directory = 'events/'.$event->getKey().'/documents';
        $photo = $this->photos->compress($file);

        if ($photo !== null) {
            $path = $directory.'/'.Str::uuid()->toString().'.'.$photo['extension'];
            Storage::disk(self::DISK)->put($path, $photo['contents']);

            return $path;
        }

        return $file->storeAs(
            $directory,
            Str::uuid()->toString().'.'.strtolower($file->guessExtension() ?? $file->getClientOriginalExtension()),
            self::DISK,
        );
    }

    /**
     * Record the stored file as the first version of the document. A photo may have been
     * compressed into another format, so its size, type, checksum and name extension come from
     * what was stored.
     */
    public function recordVersion(Document $document, UploadedFile $file, string $path, User $actor): void
    {
        $disk = Storage::disk(self::DISK);
        $isPhoto = PhotoCompressor::isPhoto($file);
        $storedExtension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $originalName = $file->getClientOriginalName();

        if ($storedExtension !== '' && strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) !== $storedExtension && $isPhoto) {
            $originalName = pathinfo($originalName, PATHINFO_FILENAME).'.'.$storedExtension;
        }

        $document->versions()->create([
            'version_no' => 1,
            'disk' => self::DISK,
            'path' => $path,
            'original_name' => $originalName,
            'mime_type' => $isPhoto ? ($disk->mimeType($path) ?: $file->getMimeType()) : $file->getMimeType(),
            'size_bytes' => $isPhoto ? $disk->size($path) : $file->getSize(),
            'sha256' => $isPhoto ? hash('sha256', (string) $disk->get($path)) : hash_file('sha256', $file->getRealPath()),
            'uploaded_by' => $actor->getKey(),
        ]);
    }

    /**
     * @param  list<string>  $paths
     */
    public function forget(array $paths): void
    {
        Storage::disk(self::DISK)->delete($paths);
    }

    /**
     * The title to use when none was given: the file name without its extension.
     */
    public function defaultTitle(UploadedFile $file): string
    {
        return pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
    }
}
