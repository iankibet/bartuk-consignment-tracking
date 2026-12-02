<script setup>
import { useUserStore } from '@iankibetsh/sh-core';
import { ShDialogForm, ShTable } from '@iankibetsh/sh-tailwind';
import { Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import { withData } from '@/lib/formDefaults';
import RowActions from '@/components/RowActions.vue';

// Days the charge clock skips. Any change recalculates containers still at
// the port, ICD or CFS.
const userStore = useUserStore();
const table = ref(null);
const reload = () => table.value?.reload();

const columns = [
    { name: 'date', label: 'Date' },
    { name: 'name', label: 'Holiday' },
    { name: 'is_recurring', label: 'Repeats' },
];
const fields = [
    { name: 'name', label: 'Name', required: true, placeholder: 'e.g. Good Friday' },
    { name: 'date', type: 'date', label: 'Date', required: true },
    {
        name: 'is_recurring',
        type: 'select',
        label: 'Repeats',
        value: 0,
        options: [{ value: 0, label: 'Only this year (Easter, Idd, gazetted days)' }, { value: 1, label: 'Every year on this day and month' }],
    },
];
const fmt = (d, recurring) => new Date(`${String(d).slice(0, 10)}T00:00:00`).toLocaleDateString(undefined, recurring ? { day: 'numeric', month: 'long' } : { weekday: 'short', day: 'numeric', month: 'long', year: 'numeric' });

const editing = ref(null);
const editOpen = computed({ get: () => editing.value !== null, set: (open) => { if (!open) editing.value = null; } });
const editData = computed(() => editing.value && { ...editing.value, is_recurring: editing.value.is_recurring ? 1 : 0 });
const actions = [
    { label: 'Edit', kind: 'edit', handler: (row) => { editing.value = row; }, permission: 'settings.public_holidays.update' },
    { label: 'Remove', kind: 'delete', url: 'admin/public-holidays:destroy', confirm: 'Remove this holiday? Charge dates will be recalculated.', permission: 'settings.public_holidays.delete' },
];
</script>

<template>
    <div class="mt-4 rounded-xl border border-line bg-surface p-4 sm:p-6">
        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm text-fg-muted">Kenya's fixed-date holidays repeat every year. Add Good Friday, Easter Monday, Idd ul-Fitr and any gazetted days for each year.</p>
            <ShDialogForm
                v-if="userStore.isAllowedTo('settings.public_holidays.create')"
                title="Add public holiday"
                action="admin/public-holidays:create"
                :fields="fields"
                submit-label="Add holiday"
                btn-class="inline-flex shrink-0 items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary transition hover:bg-primary-hover"
                @success="reload"
            >
                <template #trigger><Plus :size="17" /> Add holiday</template>
            </ShDialogForm>
        </div>
        <ShTable ref="table" endpoint="admin/public-holidays:list" :columns="columns" sort-by="date" sort-method="asc" search-placeholder="Search holidays" empty-message="No holidays yet." :cache="false">
<template #actions="{ row }"><RowActions :row="row" :actions="actions" :reload="() => table?.reload()" /></template>
            <template #cell-date="{ row }">{{ fmt(row.date, row.is_recurring) }}</template>
            <template #cell-is_recurring="{ row }">
                <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="row.is_recurring ? 'bg-primary-soft text-primary-strong' : 'bg-muted text-fg-muted'">{{ row.is_recurring ? 'Every year' : 'This year only' }}</span>
            </template>
        </ShTable>
        <ShDialogForm v-model:open="editOpen" title="Edit public holiday" action="admin/public-holidays:update" :fields="withData(fields, editData)" :current-data="editData" submit-label="Save changes" @success="reload" />
    </div>
</template>
