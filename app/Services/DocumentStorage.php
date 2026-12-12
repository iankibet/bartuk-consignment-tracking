<?php

namespace App\Services;

use App\Models\Bl;
use App\Models\Document;
use App\Models\DocumentRequest;
use App\Models\DocumentType;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DocumentStorage
{
    /** File types accepted (documents, scans, spreadsheets). */
    public const MIMES = 'pdf,jpg,jpeg,png,heic,doc,docx,xls,xlsx,csv,txt';

    public const MAX_KB = 20480;

    /** @param  array<string, mixed>  $data */
    public static function store(Bl $bl, ?UploadedFile $file, ?DocumentType $type, string $typeName, array $data, ?DocumentRequest $request): Document
    {
        $disk = null;
        $path = null;
        if ($file) {
            $disk = config('filesystems.documents_disk', 'local');
            $name = Str::limit(Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)), 80, '') ?: 'document';
            // A random folder makes the path unguessable while keeping the file's cleaned name.
            $path = $file->storeAs("documents/bl-{$bl->id}/".Str::uuid(), $name.'.'.strtolower($file->getClientOriginalExtension()), $disk);
            throw_unless($path, ValidationException::withMessages(['file' => ['The file could not be saved. Try again.']]));
        }

        try {
            return DB::transaction(function () use ($bl, $file, $type, $typeName, $data, $request, $disk, $path) {
                $document = $bl->documents()->create([
                    'document_type_id' => $type?->id,
                    'type_name' => $typeName,
                    'container_id' => $data['container_id'] ?? null,
                    'document_request_id' => $request?->id,
                    'disk' => $disk,
                    'path' => $path,
                    'original_name' => $file?->getClientOriginalName(),
                    'mime_type' => $file?->getMimeType(),
                    'size' => $file?->getSize() ?? 0,
                    'notes' => $data['notes'] ?? null,
                    'uploaded_by' => auth()->id(),
                ]);
                $request?->update(['status' => 'fulfilled', 'fulfilled_at' => now()]);
                $event = $file ? 'document_uploaded' : 'document_receipt_recorded';
                $bl->statusEvents()->create([
                    'field' => $event, 'from_value' => $typeName, 'to_value' => $document->original_name,
                    'occurred_at' => now(), 'recorded_by' => auth()->id(), 'remarks' => $document->notes,
                ]);
                $action = $file ? 'Uploaded' : 'Recorded receipt of';
                ShRepository::storeLog($event, "{$action} {$typeName} on BL {$bl->bl_number}", $bl);

                return $document->load('uploader:id,name,role');
            });
        } catch (\Throwable $e) {
            if ($path !== null) {
                Storage::disk($disk)->delete($path);
            }

            throw $e;
        }
    }
}
