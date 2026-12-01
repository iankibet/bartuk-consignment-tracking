<script setup>
import { ShDialog, ShDialogForm, ShForm, ShTable } from '@iankibetsh/sh-tailwind';
import { ChevronRight, Eye, Plus } from '@lucide/vue';
import { ref } from 'vue';
import { accessModes } from '@/lib/community';
import { spaceFields, toFormData } from './components/spaceForm';

definePage({ meta: { title: 'Community spaces', description: 'Create spaces, decide who can join, and pick moderators.' } });

const reload = ref(0);
const editing = ref(null);
const status = ref('active');

const columns = [
    { name: 'name', label: 'Space' },
    { name: 'access', label: 'Access', sortable: false },
    { name: 'members_count', label: 'Members' },
    { name: 'status', label: 'Status', sortable: false },
];
const saved = () => { editing.value = null; reload.value++; };
</script>

<template>
    <div class="rounded-[1.5rem] border border-line bg-surface p-4 sm:p-6">
        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="inline-flex rounded-xl bg-muted p-1 text-sm font-semibold" role="tablist" aria-label="Filter by status">
                <button v-for="option in ['active', 'archived']" :key="option" type="button" role="tab" :aria-selected="status === option" class="rounded-lg px-3.5 py-1.5 capitalize transition" :class="status === option ? 'bg-surface text-fg shadow-sm' : 'text-fg-muted hover:text-fg'" @click="status = option">{{ option }}</button>
            </div>
            <ShDialogForm
                v-if-user-can="'community_admin.spaces.create'"
                title="New space"
                action="admin/community-spaces:create"
                :fields="spaceFields"
                :current-data="{ access: 'open' }"
                submit-label="Create space"
                success-message="Space created"
                btn-class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary hover:bg-primary-hover"
                @success="reload++"
            >
                <template #trigger><Plus :size="17" /> New space</template>
            </ShDialogForm>
        </div>

        <ShTable
            endpoint="admin/community-spaces:list"
            :columns="columns"
            :params="{ status }"
            :reload="reload"
            row-link="/spaces/{id}"
            search-placeholder="Search spaces"
            sort-by="position"
            sort-method="asc"
            empty-message="No spaces here yet."
            :cache="false"
        >
            <template #cell-name="{ row }">
                <RouterLink :to="`/spaces/${row.id}`" class="group/name flex items-center gap-3" @click.stop>
                    <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-primary-soft text-xs font-bold text-primary-strong">{{ row.name.charAt(0).toUpperCase() }}</span>
                    <span>
                        <span class="block font-semibold text-fg group-hover/name:text-primary-strong group-hover/name:underline">{{ row.name }}</span>
                        <span class="block text-xs text-fg-subtle">/{{ row.slug }}</span>
                    </span>
                </RouterLink>
            </template>
            <template #cell-access="{ row, value }">
                <span class="inline-flex items-center gap-1.5 text-sm text-fg-muted"><component :is="accessModes[value]?.icon" :size="14" />{{ accessModes[value]?.label }}</span>
                <span v-if="row.visibility === 'public' && value !== 'entitlement'" class="mt-1 flex items-center gap-1 text-xs font-semibold text-emerald-700 dark:text-emerald-300"><Eye :size="12" /> Open to read</span>
            </template>
            <template #cell-status="{ value }">
                <span class="rounded-md px-2 py-0.5 text-xs font-semibold capitalize" :class="value === 'active' ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : 'bg-muted text-fg-subtle'">{{ value }}</span>
            </template>
            <template #actions="{ row }">
                <button v-if-user-can="'community_admin.spaces.update'" type="button" class="rounded-lg px-2.5 py-1.5 text-sm font-semibold text-fg-muted hover:bg-muted hover:text-fg" @click.stop="editing = toFormData(row)">Edit</button>
                <RouterLink :to="`/spaces/${row.id}`" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-sm font-semibold text-primary-strong transition hover:bg-primary-soft" :aria-label="`Manage ${row.name}`" @click.stop>
                    Manage <ChevronRight :size="16" />
                </RouterLink>
            </template>
        </ShTable>

        <ShDialog :open="!!editing" title="Edit space" @update:open="(v) => { if (!v) editing = null }">
            <ShForm
                v-if="editing"
                :key="editing.id"
                action="admin/community-spaces:update"
                :fields="spaceFields"
                :current-data="editing"
                submit-label="Save changes"
                success-message="Space updated"
                @success="saved"
            />
        </ShDialog>
    </div>
</template>
