<?php

namespace App\Streams\Admin;

use App\Models\BlCategory;
use App\Models\BlCharge;
use App\Models\ChargeTemplate;
use App\Models\DocumentType;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * BL categories and their preset charges. Staff and admins manage them;
 * charges typed on a BL are added here automatically (source "custom").
 */
#[Permission('bl_categories')]
class BlCategoriesStream extends Stream
{
    #[Permission('bl_categories.list')]
    public function list(): Response
    {
        return BlCategory::query()
            ->select(['id', 'name', 'description', 'is_active', 'created_at'])
            ->withCount(['chargeTemplates', 'documentTypes', 'bls'])
            ->tableResponse(['name', 'description']);
    }

    /** @return array{status: string, category: BlCategory, payees: array<int, array{value: string, label: string}>} */
    #[Permission('bl_categories.list')]
    public function get(?int $id = null): array
    {
        return [
            'status' => 'success',
            'category' => BlCategory::query()->withCount(['bls', 'chargeTemplates', 'documentTypes'])->findOrFail($id ?? request()->integer('id')),
            'payees' => collect(BlCharge::PAYEES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
        ];
    }

    /** @return array{status: string, category: BlCategory} */
    #[Permission('bl_categories.create')]
    public function create(): array
    {
        return $this->persist(new BlCategory);
    }

    /** @return array{status: string, category: BlCategory} */
    #[Permission('bl_categories.update')]
    public function update(?int $id = null): array
    {
        return $this->persist(BlCategory::query()->findOrFail($id ?? request()->integer('id')));
    }

    // ── preset charges ───────────────────────────────────────────────

    #[Permission('bl_categories.list')]
    public function templates(?int $categoryId = null): Response
    {
        return ChargeTemplate::query()
            ->where('bl_category_id', $categoryId ?? request()->integer('bl_category_id'))
            ->select(['id', 'bl_category_id', 'authority', 'name', 'amount', 'currency', 'is_active', 'source', 'created_at'])
            ->tableResponse(['name']);
    }

    /** @return array{status: string, template: ChargeTemplate} */
    #[Permission('bl_categories.update')]
    public function saveTemplate(): array
    {
        $template = request()->integer('id') ? ChargeTemplate::query()->findOrFail(request()->integer('id')) : new ChargeTemplate;
        $categoryId = $template->bl_category_id ?? request()->integer('bl_category_id');
        BlCategory::query()->findOrFail($categoryId);

        $data = Validator::validate(request()->all(), [
            'authority' => ['required', Rule::in(array_keys(BlCharge::PAYEES))],
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('charge_templates', 'name')
                    ->where('bl_category_id', $categoryId)
                    ->where('authority', request()->input('authority'))
                    ->ignore($template->id),
            ],
            'amount' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', Rule::in(['KES', 'USD'])],
            'is_active' => ['boolean'],
        ], ['name.unique' => 'This category already has that charge for that payee.']);

        $template->fill([...$data, 'bl_category_id' => $categoryId]);
        if (! $template->exists) {
            $template->fill(['source' => 'preset', 'created_by' => auth()->id()]);
        }
        $template->save();
        ShRepository::storeLog('charge_template_saved', "Saved preset charge {$template->name}", $template);

        return ['status' => 'success', 'template' => $template->fresh()];
    }

    /** @return array{status: string, message: string} */
    #[Permission('bl_categories.update')]
    public function deleteTemplate(?int $id = null): array
    {
        $template = ChargeTemplate::query()->findOrFail($id ?? request()->integer('id'));
        $template->delete(); // charges already on BLs keep their own copy of the details
        ShRepository::storeLog('charge_template_deleted', "Removed preset charge {$template->name}", $template);

        return ['status' => 'success', 'message' => 'Preset charge removed'];
    }

    // ── document types (the BL's document checklist) ─────────────────

    #[Permission('bl_categories.list')]
    public function documentTypes(?int $categoryId = null): Response
    {
        return DocumentType::query()
            ->where('bl_category_id', $categoryId ?? request()->integer('bl_category_id'))
            ->select(['id', 'bl_category_id', 'name', 'is_required', 'sort', 'is_active', 'source'])
            ->tableResponse(['name']);
    }

    /** @return array{status: string, type: DocumentType} */
    #[Permission('bl_categories.update')]
    public function saveDocumentType(): array
    {
        $type = request()->integer('id') ? DocumentType::query()->findOrFail(request()->integer('id')) : new DocumentType;
        $categoryId = $type->bl_category_id ?? request()->integer('bl_category_id');
        BlCategory::query()->findOrFail($categoryId);

        $data = Validator::validate(request()->all(), [
            'name' => ['required', 'string', 'max:255', Rule::unique('document_types', 'name')->where('bl_category_id', $categoryId)->ignore($type->id)],
            'is_required' => ['boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['boolean'],
        ], ['name.unique' => 'This category already has that document type.']);

        $type->fill([...$data, 'bl_category_id' => $categoryId, 'sort' => $data['sort'] ?? $type->sort ?? 0])->save();
        ShRepository::storeLog('document_type_saved', "Saved document type {$type->name}", $type);

        return ['status' => 'success', 'type' => $type->fresh()];
    }

    /** @return array{status: string, message: string} */
    #[Permission('bl_categories.update')]
    public function deleteDocumentType(?int $id = null): array
    {
        $type = DocumentType::query()->findOrFail($id ?? request()->integer('id'));
        $type->delete(); // uploaded documents keep their type name
        ShRepository::storeLog('document_type_deleted', "Removed document type {$type->name}", $type);

        return ['status' => 'success', 'message' => 'Document type removed'];
    }

    /** @return array{status: string, category: BlCategory} */
    private function persist(BlCategory $category): array
    {
        $data = Validator::validate(request()->all(), [
            'name' => ['required', 'string', 'max:255', Rule::unique('bl_categories', 'name')->ignore($category->id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
        ]);

        $category->fill($data)->save();
        $created = $category->wasRecentlyCreated;
        ShRepository::storeLog($created ? 'bl_category_created' : 'bl_category_updated', ($created ? 'Created' : 'Updated')." BL category {$category->name}", $category);

        return ['status' => 'success', 'category' => $category->fresh()];
    }
}
