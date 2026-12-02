<script setup>
import { shApis, useUserStore } from '@iankibetsh/sh-core';
import { ShDialogForm, ShTable } from '@iankibetsh/sh-tailwind';
import { ArrowLeft, LoaderCircle, Pencil, Plus } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { useBreadcrumbLabel } from '@/lib/pageMeta';
import { withData } from '@/lib/formDefaults';

definePage({ meta: { title: 'BL category', breadcrumbs: [{ label: 'BL categories', to: '/bl-categories' }] } });

const route = useRoute();
const userStore = useUserStore();
const canEdit = computed(() => userStore.isAllowedTo('bl_categories.update'));

const category = ref(null);
const payees = ref([]);
const fetchCategory = async () => {
    const { data } = await shApis.doPost('admin/bl-categories:get', { params: [Number(route.params.id)] });
    category.value = data.category;
    payees.value = data.payees;
};
onMounted(fetchCategory);
useBreadcrumbLabel(() => category.value?.name);

const categoryFields = [
    { name: 'name', label: 'Name', required: true },
    { name: 'description', type: 'textarea', rows: 2, label: 'Description' },
    { name: 'is_active', type: 'select', label: 'Status', options: [{ value: 1, label: 'Active' }, { value: 0, label: 'Inactive (not offered on BLs)' }] },
];
const categoryData = computed(() => category.value && { ...category.value, is_active: category.value.is_active ? 1 : 0 });

// ── preset charges ──────────────────────────────────────────
const table = ref(null);
const reload = () => table.value?.reload();
const params = computed(() => ({ bl_category_id: Number(route.params.id) }));
const payeeLabel = (value) => payees.value.find((p) => p.value === value)?.label ?? value;
const money = (amount, currency) => `${currency} ${Number(amount).toLocaleString(undefined, { maximumFractionDigits: 2 })}`;

const columns = [
    { name: 'name', label: 'Charge' },
    { name: 'authority', label: 'Payable to' },
    { name: 'amount', label: 'Default amount' },
    { name: 'source', label: 'Added', sortable: false },
    { name: 'is_active', label: 'Status' },
];
const templateFields = computed(() => [
    { name: 'name', label: 'Charge', required: true, placeholder: 'e.g. Wharfage' },
    { name: 'authority', type: 'select', label: 'Payable to', required: true, value: 'kpa', options: payees.value },
    { name: 'amount', type: 'number', min: 0, step: 0.01, label: 'Default amount', required: true, helper: 'Pre-filled on BLs; staff can change it per BL.' },
    { name: 'currency', type: 'select', label: 'Currency', required: true, value: 'KES', options: ['KES', 'USD'] },
    { name: 'is_active', type: 'select', label: 'Status', value: 1, options: [{ value: 1, label: 'Offered on BLs' }, { value: 0, label: 'Hidden' }] },
]);
// ── document types (the BL document checklist) ─────────────
const docTable = ref(null);
const reloadDocs = () => docTable.value?.reload();
const docColumns = [
    { name: 'name', label: 'Document' },
    { name: 'is_required', label: 'Required' },
    { name: 'sort', label: 'Order' },
    { name: 'source', label: 'Added', sortable: false },
    { name: 'is_active', label: 'Status' },
];
const docFields = [
    { name: 'name', label: 'Document', required: true, placeholder: 'e.g. Commercial invoice' },
    { name: 'is_required', type: 'select', label: 'Required on every BL?', value: 1, options: [{ value: 1, label: 'Required (flagged when missing)' }, { value: 0, label: 'Optional' }] },
    { name: 'sort', type: 'number', min: 0, label: 'Order in the checklist', value: 0 },
    { name: 'is_active', type: 'select', label: 'Status', value: 1, options: [{ value: 1, label: 'In the checklist' }, { value: 0, label: 'Hidden' }] },
];
const editingDoc = ref(null);
const editDocOpen = computed({ get: () => editingDoc.value !== null, set: (open) => { if (!open) editingDoc.value = null; } });
const editDocData = computed(() => editingDoc.value && { ...editingDoc.value, is_required: editingDoc.value.is_required ? 1 : 0, is_active: editingDoc.value.is_active ? 1 : 0 });
const docActions = [
    { label: 'Edit', handler: (row) => { editingDoc.value = row; }, permission: 'bl_categories.update' },
    { label: 'Remove', url: 'admin/bl-categories:deleteDocumentType', confirm: 'Remove this document type? Files already uploaded keep their name.', permission: 'bl_categories.update', class: 'text-red-700 dark:text-red-300' },
];

const editing = ref(null);
const editOpen = computed({ get: () => editing.value !== null, set: (open) => { if (!open) editing.value = null; } });
const editData = computed(() => editing.value && { ...editing.value, is_active: editing.value.is_active ? 1 : 0 });
const actions = [
    { label: 'Edit', handler: (row) => { editing.value = row; }, permission: 'bl_categories.update' },
    { label: 'Remove', url: 'admin/bl-categories:deleteTemplate', confirm: 'Remove this preset? Charges already on BLs stay as they are.', permission: 'bl_categories.update', class: 'text-red-700 dark:text-red-300' },
];
</script>

<template>
    <div>
        <div v-if="!category" class="grid min-h-[20rem] place-items-center text-fg-muted"><LoaderCircle :size="26" class="animate-spin" /></div>
        <section v-else class="space-y-6">
            <RouterLink to="/bl-categories" class="inline-flex items-center gap-2 text-sm font-semibold text-fg-muted hover:text-fg"><ArrowLeft :size="17" /> Back to categories</RouterLink>

            <div class="flex flex-col gap-4 rounded-[1.5rem] border border-line bg-surface p-6 sm:flex-row sm:items-start sm:justify-between sm:p-8">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-[0.15em] text-fg-subtle">BL category</p>
                    <h1 class="mt-1 text-2xl font-semibold tracking-tight text-fg">{{ category.name }}</h1>
                    <p v-if="category.description" class="mt-2 text-sm text-fg-muted">{{ category.description }}</p>
                    <p class="mt-2 text-sm text-fg-subtle">{{ category.bls_count }} BL(s) · {{ category.is_active ? 'Active' : 'Inactive' }}</p>
                </div>
                <ShDialogForm
                    v-if="canEdit"
                    title="Edit category"
                    action="admin/bl-categories:update"
                    :fields="withData(categoryFields, categoryData)"
                    :current-data="categoryData"
                    submit-label="Save changes"
                    success-message="Category updated"
                    btn-class="inline-flex items-center gap-2 rounded-xl border border-line bg-surface px-4 py-2.5 text-sm font-semibold text-fg-muted hover:text-fg"
                    @success="fetchCategory"
                >
                    <template #trigger><Pencil :size="16" /> Edit</template>
                </ShDialogForm>
            </div>

            <div class="rounded-[1.5rem] border border-line bg-surface p-6">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="font-semibold text-fg">Preset charges</h2>
                        <p class="mt-0.5 text-sm text-fg-muted">Offered when adding charges to a {{ category.name }} BL. New charges typed on a BL are added here as "From a BL".</p>
                    </div>
                    <ShDialogForm
                        v-if="canEdit"
                        title="Add preset charge"
                        action="admin/bl-categories:saveTemplate"
                        :fields="templateFields"
                        :pre-submit="(data) => ({ ...data, bl_category_id: category.id })"
                        submit-label="Add charge"
                        success-message="Preset added"
                        btn-class="inline-flex shrink-0 items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary transition hover:bg-primary-hover"
                        @success="reload"
                    >
                        <template #trigger><Plus :size="17" /> Add charge</template>
                    </ShDialogForm>
                </div>
                <div class="mt-4">
                    <ShTable ref="table" endpoint="admin/bl-categories:templates" :params="params" :columns="columns" :actions="actions" sort-by="name" sort-method="asc" search-placeholder="Search charges" empty-message="No preset charges yet." :cache="false">
                        <template #cell-authority="{ row }">{{ payeeLabel(row.authority) }}</template>
                        <template #cell-amount="{ row }"><span class="whitespace-nowrap">{{ money(row.amount, row.currency) }}</span></template>
                        <template #cell-source="{ row }"><span class="text-sm text-fg-muted">{{ row.source === 'custom' ? 'From a BL' : 'Set up here' }}</span></template>
                        <template #cell-is_active="{ row }">
                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="row.is_active ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : 'bg-muted text-fg-muted'">{{ row.is_active ? 'Offered' : 'Hidden' }}</span>
                        </template>
                    </ShTable>
                </div>
            </div>

            <div class="rounded-[1.5rem] border border-line bg-surface p-6">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="font-semibold text-fg">Documents</h2>
                        <p class="mt-0.5 text-sm text-fg-muted">The checklist on every {{ category.name }} BL. Required ones are flagged when missing. New types uploaded on a BL are added here as optional.</p>
                    </div>
                    <ShDialogForm
                        v-if="canEdit"
                        title="Add document type"
                        action="admin/bl-categories:saveDocumentType"
                        :fields="docFields"
                        :pre-submit="(data) => ({ ...data, bl_category_id: category.id })"
                        submit-label="Add document"
                        success-message="Document type added"
                        btn-class="inline-flex shrink-0 items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary transition hover:bg-primary-hover"
                        @success="reloadDocs"
                    >
                        <template #trigger><Plus :size="17" /> Add document</template>
                    </ShDialogForm>
                </div>
                <div class="mt-4">
                    <ShTable ref="docTable" endpoint="admin/bl-categories:documentTypes" :params="params" :columns="docColumns" :actions="docActions" sort-by="sort" sort-method="asc" search-placeholder="Search documents" empty-message="No document types yet." :cache="false">
                        <template #cell-is_required="{ row }">
                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="row.is_required ? 'bg-amber-500/10 text-amber-700 dark:text-amber-300' : 'bg-muted text-fg-muted'">{{ row.is_required ? 'Required' : 'Optional' }}</span>
                        </template>
                        <template #cell-source="{ row }"><span class="text-sm text-fg-muted">{{ row.source === 'custom' ? 'From a BL' : 'Set up here' }}</span></template>
                        <template #cell-is_active="{ row }">
                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="row.is_active ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : 'bg-muted text-fg-muted'">{{ row.is_active ? 'In checklist' : 'Hidden' }}</span>
                        </template>
                    </ShTable>
                </div>
            </div>

            <ShDialogForm v-model:open="editDocOpen" title="Edit document type" action="admin/bl-categories:saveDocumentType" :fields="withData(docFields, editDocData)" :current-data="editDocData" submit-label="Save changes" success-message="Document type updated" @success="reloadDocs" />
            <ShDialogForm v-model:open="editOpen" title="Edit preset charge" action="admin/bl-categories:saveTemplate" :fields="withData(templateFields, editData)" :current-data="editData" submit-label="Save changes" success-message="Preset updated" @success="reload" />
        </section>
    </div>
</template>
