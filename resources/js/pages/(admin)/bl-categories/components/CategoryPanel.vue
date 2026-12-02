<script setup>
import { shApis, useUserStore } from '@iankibetsh/sh-core';
import { ShDialogForm, ShTable, ShTabs } from '@iankibetsh/sh-tailwind';
import { FileText, LoaderCircle, Pencil, Plus, Receipt } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import { withData } from '@/lib/formDefaults';
import RowActions from '@/components/RowActions.vue';

// One BL category in a URL drawer (popup "BlCategory"): its details, preset
// charges and document checklist, managed in place. Opened from the list.
const props = defineProps({ id: { type: Number, required: true } });

const userStore = useUserStore();
const canEdit = computed(() => userStore.isAllowedTo('bl_categories.update'));

const category = ref(null);
const payees = ref([]);
const load = async () => {
    const { data } = await shApis.doPost('admin/bl-categories:get', { params: [props.id] });
    category.value = data.category;
    payees.value = data.payees;
};
onMounted(load);

const tab = ref('charges');
const tabs = computed(() => [
    { key: 'charges', label: 'Charges', icon: Receipt, count: category.value?.charge_templates_count },
    { key: 'documents', label: 'Documents', icon: FileText, count: category.value?.document_types_count },
]);

const params = computed(() => ({ bl_category_id: props.id }));
const money = (amount, currency) => `${currency} ${Number(amount).toLocaleString(undefined, { maximumFractionDigits: 2 })}`;
const yesNo = (on, yes, no) => [{ value: 1, label: yes }, { value: 0, label: no }];
const asFlags = (row, ...keys) => row && { ...row, ...Object.fromEntries(keys.map((k) => [k, row[k] ? 1 : 0])) };
const sourceLabel = (row) => (row.source === 'custom' ? 'From a BL' : 'Set up here');
const pill = (on) => (on ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : 'bg-muted text-fg-muted');
const btnPrimary = 'inline-flex shrink-0 items-center gap-2 rounded-xl bg-primary px-3.5 py-2 text-sm font-semibold text-on-primary transition hover:bg-primary-hover';

// ── category details ────────────────────────────────────────
const categoryFields = [
    { name: 'name', label: 'Name', required: true },
    { name: 'description', type: 'textarea', rows: 2, label: 'Description' },
    { name: 'is_active', type: 'select', label: 'Status', options: yesNo(true, 'Active', 'Inactive (not offered on BLs)') },
];
const categoryData = computed(() => asFlags(category.value, 'is_active'));

// ── charges ─────────────────────────────────────────────────
const chargesTable = ref(null);
const chargeColumns = [
    { name: 'name', label: 'Charge' },
    { name: 'amount', label: 'Default amount' },
    { name: 'is_active', label: 'Status' },
];
const chargeFields = computed(() => [
    { name: 'name', label: 'Charge', required: true, placeholder: 'e.g. Wharfage' },
    { name: 'authority', type: 'select', label: 'Payable to', required: true, value: 'kpa', options: payees.value },
    { name: 'amount', type: 'number', min: 0, step: 0.01, label: 'Default amount', required: true, helper: 'Pre-filled on BLs; staff can change it per BL.' },
    { name: 'currency', type: 'select', label: 'Currency', required: true, value: 'KES', options: ['KES', 'USD'] },
    { name: 'is_active', type: 'select', label: 'Status', value: 1, options: yesNo(true, 'Offered on BLs', 'Hidden') },
]);
const payeeLabel = (value) => payees.value.find((p) => p.value === value)?.label ?? value;
const editingCharge = ref(null);
const chargeOpen = computed({ get: () => editingCharge.value !== null, set: (o) => { if (!o) editingCharge.value = null; } });
const chargeData = computed(() => asFlags(editingCharge.value, 'is_active'));
const chargeSaved = () => { chargesTable.value?.reload(); load(); };
const chargeActions = [
    { label: 'Edit', kind: 'edit', handler: (row) => { editingCharge.value = row; }, permission: 'bl_categories.update' },
    { label: 'Remove', kind: 'delete', url: 'admin/bl-categories:deleteTemplate', confirm: 'Remove this preset? Charges already on BLs stay as they are.', permission: 'bl_categories.update' },
];

// ── documents ───────────────────────────────────────────────
const docsTable = ref(null);
const docColumns = [
    { name: 'name', label: 'Document' },
    { name: 'is_required', label: 'Required' },
    { name: 'is_active', label: 'Status' },
];
const docFields = [
    { name: 'name', label: 'Document', required: true, placeholder: 'e.g. Commercial invoice' },
    { name: 'is_required', type: 'select', label: 'Required on every BL?', value: 1, options: yesNo(true, 'Required (flagged when missing)', 'Optional') },
    { name: 'sort', type: 'number', min: 0, label: 'Position in the checklist', value: 0, helper: 'Lower comes first.' },
    { name: 'is_active', type: 'select', label: 'Status', value: 1, options: yesNo(true, 'In the checklist', 'Hidden') },
];
const editingDoc = ref(null);
const docOpen = computed({ get: () => editingDoc.value !== null, set: (o) => { if (!o) editingDoc.value = null; } });
const docData = computed(() => asFlags(editingDoc.value, 'is_required', 'is_active'));
const docSaved = () => { docsTable.value?.reload(); load(); };
const docActions = [
    { label: 'Edit', kind: 'edit', handler: (row) => { editingDoc.value = row; }, permission: 'bl_categories.update' },
    { label: 'Remove', kind: 'delete', url: 'admin/bl-categories:deleteDocumentType', confirm: 'Remove this document type? Files already uploaded keep their name.', permission: 'bl_categories.update' },
];
</script>

<template>
    <div v-if="!category" class="grid min-h-[20rem] place-items-center text-fg-muted"><LoaderCircle :size="24" class="animate-spin" /></div>
    <div v-else class="space-y-5">
        <!-- header -->
        <div class="flex items-start justify-between gap-4 rounded-2xl bg-muted/60 p-4">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-lg font-semibold text-fg">{{ category.name }}</h2>
                    <span class="rounded-full px-2 py-0.5 text-xs font-semibold" :class="pill(category.is_active)">{{ category.is_active ? 'Active' : 'Inactive' }}</span>
                </div>
                <p v-if="category.description" class="mt-1 text-sm text-fg-muted">{{ category.description }}</p>
                <p class="mt-1 text-sm text-fg-subtle">Used on {{ category.bls_count }} BL{{ category.bls_count === 1 ? '' : 's' }}</p>
            </div>
            <ShDialogForm
                v-if="canEdit"
                title="Edit category"
                action="admin/bl-categories:update"
                :fields="withData(categoryFields, categoryData)"
                :current-data="categoryData"
                submit-label="Save changes"
                success-message="Category updated"
                btn-class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-line bg-surface px-3 py-1.5 text-sm font-semibold text-fg-muted hover:text-fg"
                @success="load"
            >
                <template #trigger><Pencil :size="14" /> Edit</template>
            </ShDialogForm>
        </div>

        <ShTabs v-model:tab="tab" :tabs="tabs" variant="underline">
            <!-- preset charges -->
            <template #tab-charges>
                <div class="mt-4 space-y-3">
                    <div class="flex items-start justify-between gap-3">
                        <p class="text-sm text-fg-muted">Offered when adding charges to a {{ category.name }} BL. Charges typed on a BL are added here too.</p>
                        <ShDialogForm v-if="canEdit" title="Add preset charge" action="admin/bl-categories:saveTemplate" :fields="chargeFields"
                            :pre-submit="(data) => ({ ...data, bl_category_id: category.id })" submit-label="Add charge" success-message="Preset added" :btn-class="btnPrimary" @success="chargeSaved">
                            <template #trigger><Plus :size="16" /> Add</template>
                        </ShDialogForm>
                    </div>
                    <ShTable ref="chargesTable" endpoint="admin/bl-categories:templates" :params="params" :columns="chargeColumns"
                        sort-by="name" sort-method="asc" search-placeholder="Search charges" empty-message="No preset charges yet." :cache="false">
<template #actions="{ row }"><RowActions :row="row" :actions="chargeActions" :reload="() => chargesTable?.reload()" /></template>
                        <template #cell-name="{ row }">
                            <p class="font-semibold text-fg">{{ row.name }}</p>
                            <p class="text-xs text-fg-subtle">{{ payeeLabel(row.authority) }} · {{ sourceLabel(row) }}</p>
                        </template>
                        <template #cell-amount="{ row }"><span class="whitespace-nowrap font-medium">{{ money(row.amount, row.currency) }}</span></template>
                        <template #cell-is_active="{ row }"><span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="pill(row.is_active)">{{ row.is_active ? 'Offered' : 'Hidden' }}</span></template>
                    </ShTable>
                </div>
            </template>

            <!-- document checklist -->
            <template #tab-documents>
                <div class="mt-4 space-y-3">
                    <div class="flex items-start justify-between gap-3">
                        <p class="text-sm text-fg-muted">The checklist on every {{ category.name }} BL. Required ones are flagged when missing; types uploaded on a BL are added as optional.</p>
                        <ShDialogForm v-if="canEdit" title="Add document type" action="admin/bl-categories:saveDocumentType" :fields="docFields"
                            :pre-submit="(data) => ({ ...data, bl_category_id: category.id })" submit-label="Add document" success-message="Document type added" :btn-class="btnPrimary" @success="docSaved">
                            <template #trigger><Plus :size="16" /> Add</template>
                        </ShDialogForm>
                    </div>
                    <ShTable ref="docsTable" endpoint="admin/bl-categories:documentTypes" :params="params" :columns="docColumns"
                        sort-by="sort" sort-method="asc" search-placeholder="Search documents" empty-message="No document types yet." :cache="false">
<template #actions="{ row }"><RowActions :row="row" :actions="docActions" :reload="() => docsTable?.reload()" /></template>
                        <template #cell-name="{ row }">
                            <p class="font-semibold text-fg">{{ row.name }}</p>
                            <p class="text-xs text-fg-subtle">#{{ row.sort + 1 }} in checklist · {{ sourceLabel(row) }}</p>
                        </template>
                        <template #cell-is_required="{ row }">
                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="row.is_required ? 'bg-amber-500/10 text-amber-700 dark:text-amber-300' : 'bg-muted text-fg-muted'">{{ row.is_required ? 'Required' : 'Optional' }}</span>
                        </template>
                        <template #cell-is_active="{ row }"><span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="pill(row.is_active)">{{ row.is_active ? 'In checklist' : 'Hidden' }}</span></template>
                    </ShTable>
                </div>
            </template>
        </ShTabs>

        <ShDialogForm v-model:open="chargeOpen" title="Edit preset charge" action="admin/bl-categories:saveTemplate" :fields="withData(chargeFields, chargeData)" :current-data="chargeData" submit-label="Save changes" success-message="Preset updated" @success="chargeSaved" />
        <ShDialogForm v-model:open="docOpen" title="Edit document type" action="admin/bl-categories:saveDocumentType" :fields="withData(docFields, docData)" :current-data="docData" submit-label="Save changes" success-message="Document type updated" @success="docSaved" />
    </div>
</template>
