<script setup>
import { useUserStore } from '@iankibetsh/sh-core';
import { ShDialogForm, ShTable } from '@iankibetsh/sh-tailwind';
import { Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import { withData } from '@/lib/formDefaults';
import CheckboxSelect from '@/components/CheckboxSelect.vue';
import PageHeading from '@/components/PageHeading.vue';
import RowActions from '@/components/RowActions.vue';

const userStore = useUserStore();
const can = (slug) => userStore.isAllowedTo(slug);

const table = ref(null);
const editing = ref(null);
const editOpen = computed({
    get: () => editing.value !== null,
    set: (open) => { if (!open) editing.value = null; },
});

const columns = [
    { name: 'name', label: 'Client' },
    { name: 'kra_pin', label: 'KRA PIN' },
    { name: 'contact_name', label: 'Contact' },
    { name: 'phone', label: 'Phone' },
    { name: 'users_count', label: 'Logins', sortable: false },
    { name: 'is_active', label: 'Status' },
    { name: 'created_at', label: 'Added', format: 'date' },
];

const fields = [
    { name: 'name', label: 'Client name', required: true },
    { name: 'kra_pin', label: 'KRA PIN', placeholder: 'e.g. P051234567A' },
    { name: 'contact_name', label: 'Contact person' },
    { name: 'phone', type: 'phone', label: 'Phone', countryCode: 'KE' },
    { name: 'email', type: 'email', label: 'Email' },
    { name: 'address', type: 'textarea', rows: 2, label: 'Address' },
    {
        name: 'report_emails',
        component: CheckboxSelect,
        label: 'Daily report recipients',
        props: { label: 'Daily report recipients', allowCustomEmail: true },
        helper: 'Add an email address, then tick the recipients who should get the daily report.',
    },
    {
        name: 'is_active',
        type: 'select',
        label: 'Status',
        value: 1,
        options: [{ value: 1, label: 'Active' }, { value: 0, label: 'Inactive' }],
    },
];

// the select works with 1/0; the API returns booleans
const editData = computed(() => editing.value && {
    ...editing.value,
    is_active: editing.value.is_active ? 1 : 0,
    report_emails: editing.value.report_emails ?? [],
});

const actions = [
    { label: 'Edit', kind: 'edit', handler: (row) => { editing.value = row; }, permission: 'clients.update' },
    {
        label: 'Delete',
        kind: 'delete',
        url: 'admin/clients:destroy',
        confirm: 'Delete this client? This cannot be undone.',
        permission: 'clients.delete',
    },
];

const reload = () => table.value?.reload();
</script>

<template>
    <section class="space-y-5">
        <PageHeading title="Clients"
            description="Manage the importers you clear shipments for, keep their contact details up to date, and choose who receives daily status reports.">
            <ShDialogForm
                v-if="can('clients.create')"
                title="New client"
                action="admin/clients:create"
                :fields="fields"
                submit-label="Add client"
                success-message="Client added"
                btn-class="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary transition hover:bg-primary-hover"
                @success="reload"
            >
                <template #trigger><Plus :size="18" /> New client</template>
            </ShDialogForm>
        </PageHeading>

        <div class="rounded-[1.5rem] border border-line bg-surface p-4 shadow-[0_24px_70px_-45px_rgba(15,35,30,0.45)] sm:p-6">
            <ShTable
                ref="table"
                endpoint="admin/clients:list"
                :columns="columns"
               
                search-placeholder="Search by name, KRA PIN, contact or phone"
                sort-by="name"
                sort-method="asc"
                empty-message="No clients yet."
                :cache="false"
            >
<template #actions="{ row }"><RowActions :row="row" :actions="actions" :reload="() => table?.reload()" /></template>
                <template #cell-is_active="{ row }">
                    <span
                        class="rounded-full px-2.5 py-1 text-xs font-semibold"
                        :class="row.is_active ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : 'bg-muted text-fg-muted'"
                    >{{ row.is_active ? 'Active' : 'Inactive' }}</span>
                </template>
            </ShTable>
        </div>

        <ShDialogForm
            v-model:open="editOpen"
            title="Edit client"
            action="admin/clients:update"
            :fields="withData(fields, editData)"
            :current-data="editData"
            submit-label="Save changes"
            success-message="Client updated"
            @success="reload"
        />
    </section>
</template>
