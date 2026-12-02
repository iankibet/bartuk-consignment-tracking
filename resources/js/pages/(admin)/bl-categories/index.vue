<script setup>
import { useUserStore } from '@iankibetsh/sh-core';
import { ShDialogForm, ShTable } from '@iankibetsh/sh-tailwind';
import { Plus } from '@lucide/vue';
import { useRouter } from 'vue-router';

definePage({
    meta: {
        title: 'BL categories',
        description: 'Kinds of consignment with their usual charges and documents, offered on every BL of that kind.',
    },
});

const userStore = useUserStore();
const router = useRouter();

const columns = [
    { name: 'name', label: 'Category' },
    { name: 'description', label: 'Description' },
    { name: 'charge_templates_count', label: 'Preset charges', sortable: false },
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
    <section>
        <div class="mb-6 flex justify-end">
            <ShDialogForm
                v-if="userStore.isAllowedTo('bl_categories.create')"
                title="New BL category"
                action="admin/bl-categories:create"
                :fields="fields"
                submit-label="Create category"
                success-message="Category created"
                btn-class="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary transition hover:bg-primary-hover"
                @success="(r) => router.push(`/bl-categories/${r.category.id}`)"
            >
                <template #trigger><Plus :size="18" /> New category</template>
            </ShDialogForm>
        </div>
        <div class="rounded-[1.5rem] border border-line bg-surface p-4 sm:p-6">
            <ShTable endpoint="admin/bl-categories:list" :columns="columns" row-link="/bl-categories/{id}" sort-by="name" sort-method="asc" search-placeholder="Search categories" empty-message="No categories yet." :cache="false">
                <template #cell-name="{ row }">
                    <RouterLink :to="`/bl-categories/${row.id}`" class="font-semibold text-fg hover:text-primary-strong hover:underline" @click.stop>{{ row.name }}</RouterLink>
                </template>
                <template #cell-is_active="{ row }">
                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="row.is_active ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : 'bg-muted text-fg-muted'">{{ row.is_active ? 'Active' : 'Inactive' }}</span>
                </template>
            </ShTable>
        </div>
    </section>
</template>
