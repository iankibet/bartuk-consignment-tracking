<?php

namespace Tests\Feature;

use App\Models\Bl;
use App\Models\BlCategory;
use App\Models\Container;
use App\Models\Core\Department;
use App\Models\Core\DepartmentPermission;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\User;
use App\Notifications\GeneralNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * CTS012: documents vault with category document types and client requests.
 */
class DocumentsStreamTest extends TestCase
{
    use RefreshDatabase;

    private BlCategory $steel;

    private Bl $bl;

    protected function setUp(): void
    {
        parent::setUp();
        // its own disk: faking `local` would also hide the permission-module files stored there
        config(['filesystems.documents_disk' => 'documents']);
        Storage::fake('documents');
        Notification::fake();
        $this->steel = BlCategory::query()->create(['name' => 'Steel']);
        foreach ([['Bill of lading', true], ['Commercial invoice', true], ['Packing list', false]] as $i => [$name, $required]) {
            DocumentType::query()->create(['bl_category_id' => $this->steel->id, 'name' => $name, 'is_required' => $required, 'sort' => $i]);
        }
        $this->bl = Bl::factory()->create(['bl_category_id' => $this->steel->id]);
    }

    public function test_the_checklist_comes_from_the_category_and_flags_missing_documents(): void
    {
        $summary = $this->stream('ops/documents', 'summary', [$this->bl->id], $this->staffToken())->assertOk()->json();

        $this->assertSame(['Bill of lading', 'Commercial invoice', 'Packing list'], array_column($summary['checklist'], 'name'));
        $this->assertSame(2, $summary['required_total']);
        $this->assertSame(0, $summary['required_present']);
        $this->assertSame(['Bill of lading', 'Commercial invoice'], $summary['missing']);
    }

    public function test_staff_upload_files_and_new_types_join_the_category(): void
    {
        $token = $this->staffToken();
        $invoice = DocumentType::query()->where('name', 'Commercial invoice')->firstOrFail();

        $this->stream('ops/documents', 'upload', [], $token, [
            'bl_id' => $this->bl->id, 'document_type_id' => $invoice->id, 'file' => UploadedFile::fake()->create('INV-2041.pdf', 120, 'application/pdf'),
        ])->assertOk()->assertJsonPath('document.type_name', 'Commercial invoice')->assertJsonMissingPath('document.path');

        $this->stream('ops/documents', 'upload', [], $token, [
            'bl_id' => $this->bl->id, 'type_name' => 'Mill test certificate', 'file' => UploadedFile::fake()->create('mtc.pdf', 50, 'application/pdf'),
        ])->assertOk();

        $custom = DocumentType::query()->where('name', 'Mill test certificate')->firstOrFail();
        $this->assertSame([$this->steel->id, false, 'custom'], [$custom->bl_category_id, $custom->is_required, $custom->source]);

        $summary = $this->stream('ops/documents', 'summary', [$this->bl->id], $token)->json();
        $this->assertSame(1, $summary['required_present']);
        $this->assertSame(['Bill of lading'], $summary['missing']);
        $this->assertContains('Mill test certificate', array_column($summary['checklist'], 'name'));

        $document = Document::query()->where('original_name', 'INV-2041.pdf')->firstOrFail();
        Storage::disk('documents')->assertExists($document->path);
        $this->assertStringStartsWith("documents/bl-{$this->bl->id}/", $document->path);
        $this->assertSame(['document_uploaded', 'document_uploaded'], $this->bl->statusEvents()->pluck('field')->all());
    }

    public function test_uploads_are_checked(): void
    {
        $token = $this->staffToken();
        $foodType = DocumentType::query()->create(['bl_category_id' => BlCategory::query()->create(['name' => 'Food'])->id, 'name' => 'Port Health cert']);

        $this->stream('ops/documents', 'upload', [], $token, ['bl_id' => $this->bl->id, 'type_name' => 'X', 'file' => UploadedFile::fake()->create('run.exe', 10)])
            ->assertUnprocessable()->assertJsonValidationErrors(['file']);
        $this->stream('ops/documents', 'upload', [], $token, ['bl_id' => $this->bl->id, 'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])
            ->assertUnprocessable()->assertJsonValidationErrors(['type_name']);
        $this->stream('ops/documents', 'upload', [], $token, ['bl_id' => $this->bl->id, 'document_type_id' => $foodType->id, 'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])
            ->assertUnprocessable()->assertJsonValidationErrors(['document_type_id']);
        $this->stream('ops/documents', 'upload', [], $token, ['bl_id' => $this->bl->id, 'type_name' => 'Big', 'file' => UploadedFile::fake()->create('big.pdf', 25000, 'application/pdf')])
            ->assertUnprocessable()->assertJsonValidationErrors(['file']);
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_staff_can_record_a_document_without_a_file_and_keep_the_client_request_open(): void
    {
        $token = $this->staffToken();
        $invoice = DocumentType::query()->where('name', 'Commercial invoice')->firstOrFail();
        $request = $this->bl->documentRequests()->create([
            'document_type_id' => $invoice->id, 'type_name' => $invoice->name,
        ]);

        $receiptId = $this->stream('ops/documents', 'upload', [], $token, [
            'bl_id' => $this->bl->id, 'document_type_id' => $invoice->id, 'notes' => 'Paper copy',
        ])->assertOk()
            ->assertJsonPath('document.original_name', null)
            ->assertJsonPath('document.notes', 'Paper copy')
            ->json('document.id');

        $this->assertDatabaseHas('documents', ['id' => $receiptId, 'path' => null, 'document_request_id' => null]);
        $this->assertSame([], Storage::disk('documents')->allFiles());
        $this->assertSame('open', $request->fresh()->status);
        $this->assertSame('document_receipt_recorded', $this->bl->statusEvents()->firstOrFail()->field);
        $this->stream('ops/documents', 'summary', [$this->bl->id], $token)->assertOk()
            ->assertJsonPath('required_present', 1)
            ->assertJsonPath('missing', ['Bill of lading'])
            ->assertJsonPath('checklist.1.documents.0.id', $receiptId);
        $this->stream('ops/documents', 'download', [$receiptId], $token)->assertNotFound();

        $this->stream('ops/documents', 'destroy', [], $token, ['id' => $receiptId])->assertOk();
        $this->assertDatabaseMissing('documents', ['id' => $receiptId]);
        $this->assertSame('document_receipt_removed', $this->bl->statusEvents()->firstOrFail()->field);
    }

    public function test_staff_can_request_attach_or_mark_missing_documents_from_the_bl(): void
    {
        $token = $this->staffToken();
        $clientToken = User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => $this->bl->client_id])
            ->createToken('t')->plainTextToken;
        $invoice = DocumentType::query()->where('name', 'Commercial invoice')->firstOrFail();
        $bill = DocumentType::query()->where('name', 'Bill of lading')->firstOrFail();
        $mark = ['bl_id' => $this->bl->id, 'document_type_id' => $invoice->id];
        $attach = ['bl_id' => $this->bl->id, 'document_type_id' => $bill->id];
        $this->stream('ops/documents', 'markProvided', [], $clientToken, $mark)->assertForbidden();
        $this->stream('ops/documents', 'attach', [], $clientToken, $attach)->assertForbidden();
        $requestId = $this->stream('ops/documents', 'requestDocument', [], $token, $mark)
            ->assertOk()
            ->assertJsonPath('request.document_type_id', $invoice->id)
            ->assertJsonPath('request.type_name', 'Commercial invoice')
            ->json('request.id');
        $this->stream('ops/documents', 'summary', [$this->bl->id], $token)
            ->assertOk()->assertJsonPath('checklist.1.open_request.id', $requestId);

        $otherContainer = Container::factory()->create();
        $this->stream('ops/documents', 'markProvided', [], $token, [...$mark, 'container_id' => $otherContainer->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['container_id']);

        $container = Container::factory()->for($this->bl)->create();
        $receipt = [...$mark, 'container_id' => $container->id, 'notes' => 'Paper copy at the gate'];
        $this->stream('ops/documents', 'markProvided', [], $token, $receipt)->assertOk();
        $this->stream('ops/documents', 'markProvided', [], $token, $receipt)->assertOk();
        $this->assertSame(1, $this->bl->documents()->where('document_type_id', $invoice->id)->count());
        $this->assertDatabaseHas('document_requests', ['id' => $requestId, 'status' => 'open']);

        $this->stream('ops/documents', 'attach', [], $token, $attach)
            ->assertUnprocessable()->assertJsonValidationErrors(['file']);
        $this->stream('ops/documents', 'attach', [], $token, [
            ...$attach, 'file' => UploadedFile::fake()->create('bl.pdf', 10, 'application/pdf'),
        ])->assertOk()->assertJsonPath('document.original_name', 'bl.pdf');

        $this->stream('ops/documents', 'summary', [$this->bl->id], $token)
            ->assertOk()
            ->assertJsonPath('required_present', 2)
            ->assertJsonPath('missing', [])
            ->assertJsonPath('checklist.1.documents.0.original_name', null)
            ->assertJsonPath('checklist.1.documents.0.container.container_number', $container->container_number)
            ->assertJsonPath('checklist.1.documents.0.notes', 'Paper copy at the gate');
    }

    public function test_clients_upload_only_against_an_open_request(): void
    {
        $client = User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => $this->bl->client_id]);
        $clientToken = $client->createToken('t')->plainTextToken;
        $staff = User::factory()->create(['role' => User::ROLE_STAFF]);
        $staffToken = $staff->createToken('t')->plainTextToken;
        $invoice = DocumentType::query()->where('name', 'Commercial invoice')->firstOrFail();

        // no request: no way in
        $this->stream('ops/documents', 'upload', [], $clientToken, ['bl_id' => $this->bl->id, 'type_name' => 'X', 'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertForbidden();
        $this->stream('ops/documents', 'upload', [], $clientToken, ['bl_id' => $this->bl->id, 'type_name' => 'X'])->assertForbidden();

        $requestId = $this->stream('ops/documents', 'requestDocument', [], $staffToken, [
            'bl_id' => $this->bl->id, 'document_type_id' => $invoice->id, 'message' => 'Signed copy please',
        ])->assertOk()->json('request.id');
        Notification::assertSentTo($client, GeneralNotification::class);

        // asking twice for the same document is refused
        $this->stream('ops/documents', 'requestDocument', [], $staffToken, ['bl_id' => $this->bl->id, 'document_type_id' => $invoice->id])->assertStatus(422);

        $this->stream('ops/documents', 'respond', [], $clientToken, ['document_request_id' => $requestId])
            ->assertUnprocessable()->assertJsonValidationErrors(['file']);
        $this->assertDatabaseHas('document_requests', ['id' => $requestId, 'status' => 'open']);

        $this->stream('ops/documents', 'respond', [], $clientToken, [
            'document_request_id' => $requestId, 'file' => UploadedFile::fake()->create('invoice-signed.pdf', 80, 'application/pdf'),
        ])->assertOk();

        $this->assertDatabaseHas('document_requests', ['id' => $requestId, 'status' => 'fulfilled']);
        $this->assertDatabaseHas('documents', ['original_name' => 'invoice-signed.pdf', 'document_type_id' => $invoice->id, 'uploaded_by' => $client->id]);
        Notification::assertSentTo($staff, GeneralNotification::class);

        // the request is closed now
        $this->stream('ops/documents', 'respond', [], $clientToken, [
            'document_request_id' => $requestId, 'file' => UploadedFile::fake()->create('again.pdf', 10, 'application/pdf'),
        ])->assertNotFound();

        // clients can't delete or request
        $doc = Document::query()->firstOrFail();
        $this->stream('ops/documents', 'destroy', [], $clientToken, ['id' => $doc->id])->assertForbidden();
        $this->stream('ops/documents', 'requestDocument', [], $clientToken, ['bl_id' => $this->bl->id, 'type_name' => 'X'])->assertForbidden();
    }

    public function test_requests_on_other_clients_bls_are_out_of_reach(): void
    {
        $other = Bl::factory()->create();
        $staffToken = $this->staffToken();
        $requestId = $this->stream('ops/documents', 'requestDocument', [], $staffToken, ['bl_id' => $other->id, 'type_name' => 'Packing list'])
            ->assertOk()->json('request.id');

        $clientToken = User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => $this->bl->client_id])->createToken('t')->plainTextToken;
        $this->stream('ops/documents', 'respond', [], $clientToken, [
            'document_request_id' => $requestId, 'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
        ])->assertNotFound();
        $this->stream('ops/documents', 'summary', [$other->id], $clientToken)->assertNotFound();

        $this->stream('ops/documents', 'cancelRequest', [], $staffToken, ['id' => $requestId])->assertOk();
        $this->assertDatabaseHas('document_requests', ['id' => $requestId, 'status' => 'cancelled']);
    }

    public function test_downloads_are_signed_links_for_users_who_can_see_the_bl(): void
    {
        // the real private disk, so the link is Laravel's signed /storage route
        config(['filesystems.documents_disk' => 'local']);
        $staffToken = $this->staffToken();
        $this->stream('ops/documents', 'upload', [], $staffToken, [
            'bl_id' => $this->bl->id, 'type_name' => 'Bill of lading', 'file' => UploadedFile::fake()->createWithContent('bl.pdf', '%PDF-1.4 test'),
        ])->assertOk();
        $document = Document::query()->firstOrFail();

        try {
            $url = $this->stream('ops/documents', 'download', [$document->id], $staffToken)->assertOk()->json('url');
            $this->assertStringContainsString('signature=', $url);

            Auth::forgetGuards();
            $this->get($url)->assertOk()->assertStreamedContent('%PDF-1.4 test');
            $this->get(str_replace('signature=', 'signature=x', $url))->assertForbidden();
            $this->travel(Document::LINK_MINUTES + 1)->minutes();
            $this->get($url)->assertForbidden();
            $this->travelBack();

            $mine = User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => $this->bl->client_id])->createToken('t')->plainTextToken;
            $this->stream('ops/documents', 'download', [$document->id], $mine)->assertOk();
            $stranger = User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => Bl::factory()->create()->client_id])->createToken('t')->plainTextToken;
            $this->stream('ops/documents', 'download', [$document->id], $stranger)->assertNotFound();
        } finally {
            $document->delete(); // removes the file from the real disk
        }
    }

    public function test_deleting_a_document_or_its_bl_removes_the_file(): void
    {
        $token = $this->staffToken();
        $this->stream('ops/documents', 'upload', [], $token, [
            'bl_id' => $this->bl->id, 'type_name' => 'Bill of lading', 'file' => UploadedFile::fake()->create('bl.pdf', 10, 'application/pdf'),
        ])->assertOk();
        $first = Document::query()->firstOrFail();

        $this->stream('ops/documents', 'destroy', [], $token, ['id' => $first->id])->assertOk();
        Storage::disk('documents')->assertMissing($first->path);

        $this->stream('ops/documents', 'upload', [], $token, [
            'bl_id' => $this->bl->id, 'type_name' => 'Bill of lading', 'file' => UploadedFile::fake()->create('bl2.pdf', 10, 'application/pdf'),
        ])->assertOk();
        $second = Document::query()->firstOrFail();
        $admin = $this->adminToken();
        $this->stream('ops/bls', 'destroy', [], $admin, ['id' => $this->bl->id])->assertOk();
        Storage::disk('documents')->assertMissing($second->path);
    }

    public function test_categories_manage_their_document_types(): void
    {
        $token = $this->staffToken();
        $this->stream('admin/bl-categories', 'saveDocumentType', [], $token, ['bl_category_id' => $this->steel->id, 'name' => 'IDF', 'is_required' => 1])
            ->assertOk()->assertJsonPath('type.is_required', true);
        $this->stream('admin/bl-categories', 'saveDocumentType', [], $token, ['bl_category_id' => $this->steel->id, 'name' => 'IDF'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->stream('admin/bl-categories', 'documentTypes', [$this->steel->id], $token)->assertOk()->assertJsonCount(4, 'data.data');
    }

    private function staffToken(): string
    {
        return User::factory()->create(['role' => User::ROLE_STAFF])->createToken('t')->plainTextToken;
    }

    private function adminToken(): string
    {
        $department = Department::query()->create(['name' => 'Admins']);
        DepartmentPermission::query()->create([
            'department_id' => $department->id, 'module' => 'bls', 'permissions' => json_encode(['delete']),
        ]);

        return User::factory()->create(['role' => 'admin', 'department_id' => $department->id])->createToken('t')->plainTextToken;
    }

    /**
     * @param  array<int, mixed>  $params
     * @param  array<string, mixed>  $data
     */
    private function stream(string $stream, string $action, array $params, ?string $token, array $data = []): TestResponse
    {
        Auth::forgetGuards();

        return $this->post('/api/streamline', [
            'stream' => $stream, 'action' => $action, 'params' => $params, ...$data,
        ], ['Accept' => 'application/json', ...($token ? ['Authorization' => 'Bearer '.$token] : [])]);
    }
}
