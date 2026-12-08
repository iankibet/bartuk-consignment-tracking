<script setup>
import { shApis, useUserStore } from '@iankibetsh/sh-core';
import { ShDialogForm, ShTable } from '@iankibetsh/sh-tailwind';
import { Plus } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import { withData } from '@/lib/formDefaults';
import PageHeading from '@/components/PageHeading.vue';
import RowActions from '@/components/RowActions.vue';

const userStore = useUserStore();
const can = (slug) => userStore.isAllowedTo(slug);

const ROLE_LABELS = { staff: 'Agent staff', client: 'Client (read-only)', admin: 'Administrator', super_admin: 'Administrator' };
const roleOptions = [
    { value: 'staff', label: ROLE_LABELS.staff },
    { value: 'client', label: ROLE_LABELS.client },
];

const clients = ref([]);
onMounted(async () => {
    if (!can('clients.list')) return;
    const { data } = await shApis.doPost('admin/clients:options');
    clients.value = data.data ?? [];
});

const table = ref(null);
const reload = () => table.value?.reload();

const columns = [
    { name: 'name', label: 'Name' },
    { name: 'email', label: 'Email address' },
    { name: 'phone', label: 'Phone' },
    { name: 'role', label: 'Role' },
    { name: 'client', label: 'Client' },
    { name: 'created_at', label: 'Added', format: 'date' },
];

const detailFields = (passwordRequired) => [
    { name: 'name', label: 'Full name', required: true },
    { name: 'email', type: 'email', label: 'Email address', required: true },
    { name: 'phone', type: 'phone', label: 'Phone', countryCode: 'KE' },
    { name: 'role', type: 'select', label: 'Role', required: true, value: 'staff', options: roleOptions },
    {
        name: 'client_id',
        type: 'select',
        label: 'Client',
        placeholder: 'Select client',
        options: clients.value,
        helper: 'Required for client logins: they only see this client\'s consignments. Ignored for staff.',
    },
    passwordRequired
        ? { name: 'password', type: 'password', label: 'Password', helper: 'At least 8 characters. Share it with the user securely.', required: true }
        : { name: 'password', type: 'password', label: 'New password', helper: 'Leave blank to keep the current password.' },
];
const createFields = computed(() => detailFields(true));
const editFields = computed(() => detailFields(false));
const passwordFields = [
    { name: 'password', type: 'password', label: 'New password', helper: 'At least 8 characters.', required: true },
    { name: 'password_confirmation', type: 'password', label: 'Confirm password', required: true },
];

// Users with the admin role are listed but managed under Admins.
const isManaged = (row) => ['staff', 'client'].includes(row.role);

const editing = ref(null);
const editOpen = computed({
    get: () => editing.value !== null,
    set: (open) => { if (!open) editing.value = null; },
});
const resetting = ref(null);
const resetOpen = computed({
    get: () => resetting.value !== null,
    set: (open) => { if (!open) resetting.value = null; },
});

const actions = [
    { label: 'Edit', kind: 'edit', handler: (row) => { editing.value = row; }, permission: 'users.update', show: isManaged },
    { label: 'Reset password', kind: 'password', handler: (row) => { resetting.value = row; }, permission: 'users.reset_password', show: isManaged },
    { label: 'Open in Admins', kind: 'view', link: '/admins/{id}', permission: 'admins.view', show: (row) => !isManaged(row) },
];
</script>

<template>
    <section class="space-y-5">
        <PageHeading title="Users"
            description="Create staff and client logins, update their access, and reset passwords. Use Admins to manage administrator accounts.">
            <ShDialogForm
                v-if="can('users.create')"
                title="New user"
                action="admin/users:create"
                :fields="createFields"
                submit-label="Create login"
                success-message="Login created"
                btn-class="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary transition hover:bg-primary-hover"
                @success="reload"
            >
                <template #trigger><Plus :size="18" /> New user</template>
            </ShDialogForm>
        </PageHeading>

        <div class="rounded-[1.5rem] border border-line bg-surface p-4 shadow-[0_24px_70px_-45px_rgba(15,35,30,0.45)] sm:p-6">
            <ShTable
                ref="table"
                endpoint="admin/users:list"
                :columns="columns"
               
                search-placeholder="Search by name, email, phone, role or client"
                sort-by="users.created_at"
                sort-method="desc"
                empty-message="No users yet."
                :cache="false"
            >
<template #actions="{ row }"><RowActions :row="row" :actions="actions" :reload="() => table?.reload()" /></template>
                <template #cell-role="{ row }">{{ ROLE_LABELS[row.role] ?? row.role }}</template>
                <template #cell-client="{ row }">{{ row.client ?? '—' }}</template>
            </ShTable>
        </div>

        <ShDialogForm
            v-model:open="editOpen"
            title="Edit user"
            action="admin/users:update"
            :fields="withData(editFields, editing)"
            :current-data="editing"
            submit-label="Save changes"
            success-message="User updated"
            @success="reload"
        />
        <ShDialogForm
            v-model:open="resetOpen"
            :title="`Reset password${resetting ? ` for ${resetting.name}` : ''}`"
            action="admin/users:resetPassword"
            :fields="passwordFields"
            :current-data="resetting && { id: resetting.id }"
            submit-label="Update password"
            success-message="Password updated"
        />
    </section>
</template>
