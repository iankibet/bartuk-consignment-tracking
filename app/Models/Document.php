<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A document received for a BL, optionally backed by a file on a private disk.
 */
#[Fillable(['bl_id', 'container_id', 'document_type_id', 'type_name', 'document_request_id', 'disk', 'path', 'original_name', 'mime_type', 'size', 'notes', 'uploaded_by'])]
#[Hidden(['disk', 'path'])]
class Document extends Model
{
    public const CONTAINER_INTERCHANGE = 'Container interchange';

    /** Minutes a download link stays valid. */
    public const LINK_MINUTES = 10;

    protected static function booted(): void
    {
        static::deleted(function (Document $document): void {
            if (! $document->hasFile()) {
                return;
            }

            $disk = Storage::disk($document->disk);
            $disk->delete($document->path);
            $disk->deleteDirectory(dirname($document->path)); // its own random folder
        });
    }

    /** @return BelongsTo<Bl, $this> */
    public function bl(): BelongsTo
    {
        return $this->belongsTo(Bl::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return BelongsTo<Container, $this> */
    public function container(): BelongsTo
    {
        return $this->belongsTo(Container::class);
    }

    public function hasFile(): bool
    {
        return $this->path !== null;
    }

    public function temporaryUrl(): string
    {
        $disposition = in_array($this->mime_type, ['application/pdf', 'image/jpeg', 'image/png'], true)
            ? 'inline'
            : 'attachment';

        return Storage::disk($this->disk)->temporaryUrl($this->path, now()->addMinutes(self::LINK_MINUTES), [
            'ResponseContentDisposition' => $disposition.'; filename="'.addslashes($this->original_name).'"',
        ]);
    }

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }
}
