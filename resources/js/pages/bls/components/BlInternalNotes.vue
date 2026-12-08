<script setup>
import { useUserStore } from '@iankibetsh/sh-core';
import { ShDialog, ShDialogForm, ShForm, ShTable } from '@iankibetsh/sh-tailwind';
import { computed, ref } from 'vue';
import RowActions from '@/components/RowActions.vue';
import { isAdminUser } from '@/lib/app';

const props = defineProps({ blId: { type: Number, required: true } });
const userStore = useUserStore();
const can = (permission) => userStore.isAllowedTo(permission);
const table = ref(null);
const params = computed(() => ({ bl_id: props.blId }));
const reload = () => table.value?.reload();

const fields = [{ name: 'body', type: 'textarea', rows: 3, label: 'Note', required: true }];
const columns = [{ name: 'body', label: 'Note', sortable: false }];
const withBl = (data) => ({ ...data, bl_id: props.blId });
const fmtTime = (value) => new Date(value).toLocaleString(undefined, {
    day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit',
});

const viewing = ref(null);
const editing = ref(null);
const viewOpen = computed({ get: () => viewing.value !== null, set: (open) => { if (!open) viewing.value = null; } });
const editOpen = computed({ get: () => editing.value !== null, set: (open) => { if (!open) editing.value = null; } });
const actions = computed(() => [
    { label: 'View', kind: 'view', handler: (row) => { viewing.value = row; } },
    {
        label: 'Edit', kind: 'edit', permission: 'bl_notes.update',
        show: (row) => row.author_id === userStore.user?.id,
        handler: (row) => { editing.value = row; },
    },
    {
        label: 'Remove', kind: 'delete', permission: 'bl_notes.delete',
        show: () => isAdminUser(userStore.user),
        url: 'ops/bl-notes:destroy', data: params.value, confirm: 'Remove this internal note?',
    },
]);
</script>

<template>
    <section class="space-y-4 rounded-[1.5rem] border border-line bg-surface p-5 sm:p-6">
        <div>
            <h2 class="font-semibold text-fg">Internal notes</h2>
            <p class="mt-1 text-sm text-fg-muted">Only staff and admins with access can see these notes.</p>
        </div>

        <ShForm v-if="can('bl_notes.create')" action="ops/bl-notes:create" :fields="fields" :pre-submit="withBl"
            submit-label="Add note" success-message="Note added" @success="reload" />

        <ShTable ref="table" endpoint="ops/bl-notes:list" :params="params" :columns="columns" :cache="false"
            pagination-style="loadMore" sort-by="id" sort-method="desc" search-placeholder="Search internal notes"
            empty-message="No internal notes yet.">
            <template #cell-body="{ row }">
                <div class="space-y-1">
                    <p class="flex flex-wrap items-baseline gap-x-2 text-xs text-fg-muted">
                        <span class="font-semibold text-fg">{{ row.author?.name ?? 'Former user' }}</span>
                        <time :datetime="row.created_at">{{ fmtTime(row.created_at) }}</time>
                        <span v-if="row.edited_at">Edited {{ fmtTime(row.edited_at) }}</span>
                    </p>
                    <p class="line-clamp-3 whitespace-pre-wrap wrap-anywhere text-sm text-fg">{{ row.body }}</p>
                </div>
            </template>
            <template #actions="{ row }"><RowActions :row="row" :actions="actions" :reload="reload" /></template>
        </ShTable>

        <ShDialog v-model:open="viewOpen" title="Internal note">
            <div v-if="viewing" class="space-y-3">
                <p class="text-sm text-fg-muted">
                    {{ viewing.author?.name ?? 'Former user' }} · {{ fmtTime(viewing.created_at) }}
                    <span v-if="viewing.edited_at"> · Edited {{ fmtTime(viewing.edited_at) }}</span>
                </p>
                <p class="whitespace-pre-wrap wrap-anywhere text-sm text-fg">{{ viewing.body }}</p>
            </div>
        </ShDialog>
        <ShDialogForm v-model:open="editOpen" title="Edit internal note" action="ops/bl-notes:update" :fields="fields"
            :current-data="editing ?? undefined" :pre-submit="withBl" submit-label="Save changes" success-message="Note updated" @success="reload" />
    </section>
</template>
