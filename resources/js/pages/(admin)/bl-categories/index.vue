<script setup>
import { useUserStore } from '@iankibetsh/sh-core';
import { ShDialogForm, ShTable, usePopups } from '@iankibetsh/sh-tailwind';
import { ChevronRight, FileText, Plus, Receipt } from '@lucide/vue';
import { onBeforeUnmount, ref } from 'vue';
import PageHeading from '@/components/PageHeading.vue';
import RowActions from '@/components/RowActions.vue';

definePage({ meta: { title: 'BL categories' } });

const userStore = useUserStore();
const popups = usePopups();
const table = ref(null);

// Each category opens in a URL drawer (CategoryPanel): it survives a refresh,
// can be shared, and closes with Back. The list reloads when it closes.
const openCategory = (row) => popups.open('BlCategory', { type: 'drawer', size: 'xl', title: 'BL category', props: { id: row.id } });
const stop = popups.onClosed(({ name }) => { if (name === 'BlCategory') table.value?.reload(); });
onBeforeUnmount(() => stop?.());

const actions = [{ label: 'Open', kind: 'view', handler: (row) => openCategory(row) }];

const columns = [
    { name: 'name', label: 'Category' },
    { name: 'charge_templates_count', label: 'Charges', sortable: false },
    { name: 'document_types_count', label: 'Documents', sortable: false },
    { name: 'bls_count', label: 'BLs', sortable: false },
    { name: 'is_active', label: 'Status' },
];
const fields = [
    { name: 'name', label: 'Name', required: true, placeholder: 'e.g. Steel, Foodstuffs, Vehicles' },
    { name: 'description', type: 'textarea', rows: 2, label: 'Description' },
];
</script>

<template>
    <section class="space-y-5">
        <PageHeading title="Bill of lading categories"
            description="Group shipments by cargo type, such as vehicles or foodstuffs. Each category sets the document checklist and offers preset charges for its bills of lading.">
            <ShDialogForm
                v-if="userStore.isAllowedTo('bl_categories.create')"
                title="New BL category"
                action="admin/bl-categories:create"
                :fields="fields"
                submit-label="Create and set up"
                success-message="Category created"
                btn-class="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary transition hover:bg-primary-hover"
                @success="(r) => { table?.reload(); openCategory(r.category); }"
            >
                <template #trigger><Plus :size="18" /> New category</template>
            </ShDialogForm>
        </PageHeading>
        <div class="rounded-[1.5rem] border border-line bg-surface p-4 sm:p-6">
            <ShTable ref="table" endpoint="admin/bl-categories:list" :columns="columns" sort-by="name" sort-method="asc" search-placeholder="Search categories" empty-message="No categories yet." :cache="false" @row-click="openCategory">
<template #actions="{ row }"><RowActions :row="row" :actions="actions" :reload="() => table?.reload()" /></template>
                <template #cell-name="{ row }">
                    <button type="button" class="group/name text-left" @click.stop="openCategory(row)">
                        <span class="flex items-center gap-1 font-semibold text-fg group-hover/name:text-primary-strong">{{ row.name }} <ChevronRight :size="15" class="text-fg-subtle transition group-hover/name:translate-x-0.5" /></span>
                        <span v-if="row.description" class="mt-0.5 line-clamp-1 block text-sm text-fg-muted">{{ row.description }}</span>
                    </button>
                </template>
                <template #cell-charge_templates_count="{ row }">
                    <span class="inline-flex items-center gap-1.5 text-sm text-fg-muted"><Receipt :size="14" /> {{ row.charge_templates_count }}</span>
                </template>
                <template #cell-document_types_count="{ row }">
                    <span class="inline-flex items-center gap-1.5 text-sm text-fg-muted"><FileText :size="14" /> {{ row.document_types_count }}</span>
                </template>
                <template #cell-is_active="{ row }">
                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="row.is_active ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : 'bg-muted text-fg-muted'">{{ row.is_active ? 'Active' : 'Inactive' }}</span>
                </template>
            </ShTable>
        </div>
    </section>
</template>
