<script setup>
import { useUserStore } from '@iankibetsh/sh-core';
import { ShDialog, ShDialogForm, ShTable } from '@iankibetsh/sh-tailwind';
import { computed, ref, watch } from 'vue';
import PageHeading from '@/components/PageHeading.vue';
import RowActions from '@/components/RowActions.vue';

const props = defineProps({
    title: String,
    item: String,
    stream: String,
    permission: String,
    columns: Array,
    fields: Array,
    ready: { type: Boolean, default: true },
    preSubmit: Function,
    createDraft: Object,
    labels: { type: Object, default: () => ({}) },
});
const user = useUserStore();
const canManage = computed(() => user.isAllowedTo(`${props.permission}.manage`));
const table = ref(null);
const record = ref(null);
watch(() => props.ready && canManage.value ? props.createDraft : null, (draft) => {
    if (draft) record.value = { is_active: true, ...draft };
}, { immediate: true });
const open = computed({ get: () => Boolean(record.value), set: (value) => { if (!value) record.value = null; } });
const currentData = computed(() => record.value && { ...record.value, is_active: record.value.is_active ? 1 : 0 });
const columns = computed(() => [...props.columns, { name: 'is_active', label: 'Status' }]);
const fields = computed(() => [
    ...props.fields,
    { name: 'is_active', type: 'select', label: 'Status', options: [{ value: 1, label: 'Active' }, { value: 0, label: 'Inactive' }] },
]);
const actions = [
    { label: 'View', kind: 'view', handler: (row) => { record.value = row; } },
];
const reload = () => table.value?.reload();
</script>

<template>
    <section class="space-y-5">
        <PageHeading :title="title">
            <button v-if="canManage && ready" type="button" class="rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary hover:bg-primary-hover"
                @click="record = { is_active: true }">Add {{ item }}</button>
        </PageHeading>
        <div class="rounded-2xl border border-line bg-surface p-4 sm:p-6">
            <ShTable ref="table" :endpoint="`${stream}:list`" :columns="columns" sort-method="asc" :cache="false">
                <template #actions="{ row }"><RowActions :row="row" :actions="actions" /></template>
                <template #cell-is_active="{ row }">{{ row.is_active ? 'Active' : 'Inactive' }}</template>
                <template #cell-roles="{ row }">
                    <div class="flex flex-wrap gap-1.5">
                        <span v-for="role in row.roles" :key="role" class="rounded-full bg-muted px-2 py-1 text-xs font-semibold text-fg-muted">{{ labels[role] ?? role }}</span>
                    </div>
                </template>
            </ShTable>
        </div>
        <ShDialogForm v-if="ready && canManage && record" v-model:open="open" :title="`${record.id ? 'Edit' : 'Add'} ${item}`" :action="`${stream}:save`"
            :fields="fields" :current-data="currentData" :pre-submit="preSubmit" :submit-label="record.id ? 'Save changes' : `Add ${item}`" @success="reload" />
        <ShDialog v-else-if="record" v-model:open="open" :title="record.name ?? record.registration">
            <dl class="space-y-2 text-sm">
                <div v-for="column in columns" :key="column.name" class="flex justify-between gap-4">
                    <dt class="text-fg-muted">{{ column.label }}</dt>
                    <dd class="text-fg">{{ column.name === 'is_active' ? (record.is_active ? 'Active' : 'Inactive') : column.name === 'roles' ? record.roles.map((role) => labels[role] ?? role).join(', ') : record[column.name] ?? '—' }}</dd>
                </div>
            </dl>
        </ShDialog>
    </section>
</template>
