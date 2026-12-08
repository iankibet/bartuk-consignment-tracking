<script setup>
import { useUserStore } from '@iankibetsh/sh-core';
import { ShDialogForm, ShTable } from '@iankibetsh/sh-tailwind';
import { Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import { withData } from '@/lib/formDefaults';
import PageHeading from '@/components/PageHeading.vue';
import RowActions from '@/components/RowActions.vue';

const userStore = useUserStore();
const table = ref(null);
const reload = () => table.value?.reload();

const columns = [
    { name: 'name', label: 'Shipping line' },
    { name: 'code', label: 'Code' },
    { name: 'default_free_days', label: 'Default free days' },
    { name: 'bls_count', label: 'BLs', sortable: false },
    { name: 'is_active', label: 'Status' },
];
const fields = [
    { name: 'name', label: 'Name', required: true, placeholder: 'e.g. Mediterranean Shipping Company' },
    { name: 'code', label: 'Code', placeholder: 'e.g. MSC' },
    {
        name: 'default_free_days',
        type: 'number',
        min: 0,
        label: 'Default free days',
        helper: 'Prefills the free days before storage and remarshalling charges start on new bills of lading. Leave blank if the allowance varies by shipment. Enter 0 for no free days.',
    },
    { name: 'is_active', type: 'select', label: 'Status', value: 1, options: [{ value: 1, label: 'Active' }, { value: 0, label: 'Inactive' }] },
];

const editing = ref(null);
const editOpen = computed({ get: () => editing.value !== null, set: (open) => { if (!open) editing.value = null; } });
const editData = computed(() => editing.value && { ...editing.value, is_active: editing.value.is_active ? 1 : 0 });
const actions = [{ label: 'Edit', kind: 'edit', handler: (row) => { editing.value = row; }, permission: 'shipping_lines.update' }];
</script>

<template>
    <section class="space-y-5">
        <PageHeading title="Shipping lines"
            description="Manage the ocean carriers used on shipments and set suggested storage and remarshalling free days for new bills of lading.">
            <ShDialogForm
                v-if="userStore.isAllowedTo('shipping_lines.create')"
                title="New shipping line"
                action="admin/shipping-lines:create"
                :fields="fields"
                submit-label="Add shipping line"
                success-message="Shipping line added"
                btn-class="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary transition hover:bg-primary-hover"
                @success="reload"
            >
                <template #trigger><Plus :size="18" /> New shipping line</template>
            </ShDialogForm>
        </PageHeading>
        <div class="rounded-[1.5rem] border border-line bg-surface p-4 sm:p-6">
            <ShTable ref="table" endpoint="admin/shipping-lines:list" :columns="columns" sort-by="name" sort-method="asc" empty-message="No shipping lines yet." :cache="false">
<template #actions="{ row }"><RowActions :row="row" :actions="actions" :reload="() => table?.reload()" /></template>
                <template #cell-is_active="{ row }">
                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="row.is_active ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : 'bg-muted text-fg-muted'">{{ row.is_active ? 'Active' : 'Inactive' }}</span>
                </template>
            </ShTable>
        </div>
        <ShDialogForm v-model:open="editOpen" title="Edit shipping line" action="admin/shipping-lines:update" :fields="withData(fields, editData)" :current-data="editData" submit-label="Save changes" success-message="Shipping line updated" @success="reload" />
    </section>
</template>
