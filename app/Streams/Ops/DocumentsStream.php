<?php

namespace App\Streams\Ops;

use App\Models\Bl;
use App\Models\Document;
use App\Models\DocumentRequest;
use App\Models\DocumentType;
use App\Models\User;
use App\Services\Notifier;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Documents on a BL. The BL's category gives the checklist of document types.
 * Staff record receipt or upload a document (new types are saved to the category); client
 * logins upload only against an open request from an agent. Files are private
 * and downloaded through short-lived signed links.
 */
#[Permission('documents')]
class DocumentsStream extends Stream
{
    /** File types accepted (documents, scans, spreadsheets). */
    public const MIMES = 'pdf,jpg,jpeg,png,heic,doc,docx,xls,xlsx,csv,txt';

    public const MAX_KB = 20480;

    /** @return array<string, mixed> */
    #[Permission('documents.view')]
    public function summary(?int $blId = null): array
    {
        $bl = $this->bl($blId);
        $types = $bl->bl_category_id
            ? DocumentType::query()->where('bl_category_id', $bl->bl_category_id)->where('is_active', true)->orderBy('sort')->orderBy('name')->get()
            : collect();
        $documents = $bl->documents()->with(['uploader:id,name,role', 'container:id,container_number'])->latest()->get();
        $requests = $bl->documentRequests()->with('requester:id,name')->orderByRaw("status = 'open' desc")->latest()->get();

        // one checklist line per type, plus lines for documents of types not (or no longer) in the category
        $checklist = $types->map(fn (DocumentType $t) => [
            'type_id' => $t->id,
            'name' => $t->name,
            'required' => $t->is_required,
            'documents' => $documents->where('document_type_id', $t->id)->values(),
            'open_request' => $requests->first(fn ($r) => $r->status === 'open' && $r->document_type_id === $t->id),
        ]);
        $others = $documents->reject(fn (Document $d) => $types->contains('id', $d->document_type_id))->groupBy('type_name')
            ->map(fn ($docs, $name) => ['type_id' => null, 'name' => $name, 'required' => false, 'documents' => $docs->values(), 'open_request' => null])
            ->values();

        $required = $checklist->where('required', true);

        return [
            'status' => 'success',
            'category' => $bl->category?->only(['id', 'name']),
            'checklist' => $checklist->concat($others)->values(),
            'required_total' => $required->count(),
            'required_present' => $required->filter(fn ($line) => $line['documents']->isNotEmpty())->count(),
            'missing' => $required->filter(fn ($line) => $line['documents']->isEmpty())->pluck('name')->values(),
            'requests' => $requests,
            'options' => [
                'types' => $types->map(fn (DocumentType $t) => ['id' => $t->id, 'name' => $t->name.($t->is_required ? '' : ' (optional)')])->values(),
                'containers' => $bl->containers()->orderBy('container_number')->get(['id', 'container_number'])
                    ->map(fn ($c) => ['id' => $c->id, 'name' => $c->container_number]),
                'accept' => '.'.str_replace(',', ',.', self::MIMES),
                'max_mb' => self::MAX_KB / 1024,
            ],
        ];
    }

    /**
     * Staff document receipt, with an optional upload. Pick a type from the category, or type a new one (saved
     * to the category as an optional type for next time).
     *
     * @return array{status: string, document: Document, message: string}
     */
    #[Permission('documents.upload')]
    public function upload(): array
    {
        return $this->saveStaffDocument();
    }

    /** @return array{status: string, document: Document, message: string} */
    #[Permission('documents.upload')]
    public function attach(): array
    {
        return $this->saveStaffDocument(fileRequired: true);
    }

    /** @return array{status: string, message: string} */
    #[Permission('documents.upload')]
    public function markProvided(): array
    {
        return DB::transaction(function (): array {
            $bl = Bl::query()->visibleTo(auth()->user())->lockForUpdate()->findOrFail(request()->integer('bl_id'));
            $data = Validator::validate(request()->all(), [
                'document_type_id' => ['required', 'integer', Rule::exists('document_types', 'id')
                    ->where('bl_category_id', $bl->bl_category_id)->where('is_active', true)->where('is_required', true)],
                ...$this->documentDetailsRules($bl),
            ]);
            $type = DocumentType::query()->findOrFail($data['document_type_id']);

            if ($bl->documents()->where('document_type_id', $type->id)->where('container_id', $data['container_id'] ?? null)->exists()) {
                return ['status' => 'success', 'message' => "{$type->name} was already provided"];
            }

            $this->store($bl, null, $type, $type->name, $data, null);

            return ['status' => 'success', 'message' => "{$type->name} marked as provided"];
        }, attempts: 3);
    }

    /** @return array{status: string, document: Document, message: string} */
    private function saveStaffDocument(bool $fileRequired = false): array
    {
        $bl = $this->bl(request()->integer('bl_id'));
        $data = Validator::validate(request()->all(), [
            'file' => [$fileRequired ? 'required' : 'nullable', 'file', 'mimes:'.self::MIMES, 'max:'.self::MAX_KB],
            'document_type_id' => ['nullable', 'integer', Rule::exists('document_types', 'id')->where('bl_category_id', $bl->bl_category_id)],
            'type_name' => ['required_without:document_type_id', 'nullable', 'string', 'max:255'],
            ...$this->documentDetailsRules($bl),
        ], [
            'type_name.required_without' => 'Pick a document type or type a new one.',
            'document_type_id.exists' => 'That document type belongs to another category.',
            'file.max' => 'The file is too large (max '.(self::MAX_KB / 1024).' MB).',
        ]);

        $type = $data['document_type_id'] ?? null ? DocumentType::query()->find($data['document_type_id']) : null;
        if (! $type && $bl->bl_category_id) {
            // a new type typed on a BL joins the category's list (as optional)
            $type = DocumentType::query()->firstOrCreate(
                ['bl_category_id' => $bl->bl_category_id, 'name' => trim($data['type_name'])],
                ['is_required' => false, 'source' => 'custom', 'sort' => 100],
            );
        }

        $file = request()->file('file');
        // An open request for a file stays open when staff only record receipt.
        $openRequest = $file && $type ? $bl->documentRequests()->where('status', 'open')->where('document_type_id', $type->id)->first() : null;
        $document = $this->store($bl, $file, $type, $type?->name ?? trim($data['type_name']), $data, $openRequest);
        $action = $file ? 'uploaded' : 'recorded as received';

        return ['status' => 'success', 'document' => $document, 'message' => "{$document->type_name} {$action}"];
    }

    private function documentDetailsRules(Bl $bl): array
    {
        return [
            'container_id' => ['nullable', 'integer', Rule::exists('containers', 'id')->where('bl_id', $bl->id)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Client upload, only against an open request on one of their BLs.
     *
     * @return array{status: string, document: Document, message: string}
     */
    #[Permission('documents.respond')]
    public function respond(): array
    {
        $request = DocumentRequest::query()->where('status', 'open')->findOrFail(request()->integer('document_request_id'));
        $bl = $this->bl($request->bl_id);
        $data = Validator::validate(request()->all(), [
            'file' => ['required', 'file', 'mimes:'.self::MIMES, 'max:'.self::MAX_KB],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['file.max' => 'The file is too large (max '.(self::MAX_KB / 1024).' MB).']);

        $type = $request->document_type_id ? DocumentType::query()->find($request->document_type_id) : null;
        $document = $this->store($bl, request()->file('file'), $type, $request->type_name, $data, $request);

        $staff = User::query()->whereIn('role', [...User::ADMIN_ROLES, User::ROLE_STAFF])->get();
        if ($staff->isNotEmpty()) {
            Notifier::send('document_received', $staff, [
                'client' => $bl->client?->name, 'type' => $request->type_name, 'bl_number' => $bl->bl_number, 'bl_id' => $bl->id,
            ]);
        }

        return ['status' => 'success', 'document' => $document, 'message' => 'Thank you, the document was sent'];
    }

    /** @return array{status: string, url: string} */
    #[Permission('documents.view')]
    public function download(?int $id = null): array
    {
        $document = Document::query()->findOrFail($id ?? request()->integer('id'));
        $this->bl($document->bl_id); // only users who can see the BL
        abort_unless($document->hasFile(), 404);
        ShRepository::storeLog('document_downloaded', "Downloaded {$document->original_name}", $document);

        return ['status' => 'success', 'url' => $document->temporaryUrl()];
    }

    /** @return array{status: string, message: string} */
    #[Permission('documents.delete')]
    public function destroy(?int $id = null): array
    {
        $document = Document::query()->findOrFail($id ?? request()->integer('id'));
        $bl = $this->bl($document->bl_id);
        $hasFile = $document->hasFile();
        $event = $hasFile ? 'document_deleted' : 'document_receipt_removed';
        DB::transaction(function () use ($document, $bl, $event): void {
            $document->delete();
            $bl->statusEvents()->create([
                'field' => $event, 'from_value' => $document->type_name, 'to_value' => $document->original_name,
                'occurred_at' => now(), 'recorded_by' => auth()->id(),
            ]);
        });
        $label = $hasFile ? $document->original_name : "receipt for {$document->type_name}";
        ShRepository::storeLog($event, "Removed {$label} from BL {$bl->bl_number}", $bl);

        return ['status' => 'success', 'message' => $hasFile ? 'Document deleted' : 'Document receipt removed'];
    }

    // ── requests to the client ───────────────────────────────────────

    /** @return array{status: string, request: DocumentRequest, message: string} */
    #[Permission('documents.request')]
    public function requestDocument(): array
    {
        $bl = $this->bl(request()->integer('bl_id'));
        $data = Validator::validate(request()->all(), [
            'document_type_id' => ['nullable', 'integer', Rule::exists('document_types', 'id')->where('bl_category_id', $bl->bl_category_id)],
            'type_name' => ['required_without:document_type_id', 'nullable', 'string', 'max:255'],
            'message' => ['nullable', 'string', 'max:2000'],
        ], ['type_name.required_without' => 'Which document do you need?']);

        $type = $data['document_type_id'] ?? null ? DocumentType::query()->find($data['document_type_id']) : null;
        $name = $type?->name ?? trim($data['type_name']);
        abort_if($bl->documentRequests()->where('status', 'open')->where('type_name', $name)->exists(), 422, "{$name} has already been requested.");

        $request = DB::transaction(function () use ($bl, $type, $name, $data) {
            $request = $bl->documentRequests()->create([
                'document_type_id' => $type?->id, 'type_name' => $name, 'message' => $data['message'] ?? null, 'requested_by' => auth()->id(),
            ]);
            $bl->statusEvents()->create([
                'field' => 'document_requested', 'to_value' => $name, 'occurred_at' => now(), 'recorded_by' => auth()->id(), 'remarks' => $request->message,
            ]);

            return $request;
        });

        $clientUsers = User::query()->where('role', User::ROLE_CLIENT)->where('client_id', $bl->client_id)->get();
        if ($clientUsers->isNotEmpty()) {
            Notifier::send('document_requested', $clientUsers, [
                'type' => $name, 'bl_number' => $bl->bl_number, 'bl_id' => $bl->id, 'message' => $request->message ?? '',
            ]);
        }
        ShRepository::storeLog('document_requested', "Requested {$name} on BL {$bl->bl_number}", $bl);

        return [
            'status' => 'success',
            'request' => $request,
            'message' => $clientUsers->isNotEmpty()
                ? "Requested. {$clientUsers->count()} client login(s) notified."
                : 'Requested, but this client has no logins to notify yet.',
        ];
    }

    /** @return array{status: string, message: string} */
    #[Permission('documents.request')]
    public function cancelRequest(?int $id = null): array
    {
        $request = DocumentRequest::query()->where('status', 'open')->findOrFail($id ?? request()->integer('id'));
        $bl = $this->bl($request->bl_id);
        $request->update(['status' => 'cancelled']);
        $bl->statusEvents()->create([
            'field' => 'document_request_cancelled', 'to_value' => $request->type_name, 'occurred_at' => now(), 'recorded_by' => auth()->id(),
        ]);

        return ['status' => 'success', 'message' => 'Request cancelled'];
    }

    /** @param  array<string, mixed>  $data */
    private function store(Bl $bl, ?UploadedFile $file, ?DocumentType $type, string $typeName, array $data, ?DocumentRequest $request): Document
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

    private function bl(?int $id): Bl
    {
        return Bl::query()->visibleTo(auth()->user())->findOrFail($id ?? request()->integer('bl_id'));
    }
}
