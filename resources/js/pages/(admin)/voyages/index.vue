<script setup>
import { shApis, useUserStore } from '@iankibetsh/sh-core';
import { ShDialogForm, ShTable } from '@iankibetsh/sh-tailwind';
import { Plus } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import PageHeading from '@/components/PageHeading.vue';
import RowActions from '@/components/RowActions.vue';

const userStore = useUserStore();
const table = ref(null);
const reload = () => table.value?.reload();

const shippingLines = ref([]);
onMounted(async () => {
    if (!userStore.isAllowedTo('bls.create')) return;
    const { data } = await shApis.doPost('ops/bls:formOptions');
    shippingLines.value = data.shipping_lines ?? [];
});

const columns = [
    { name: 'vessel_name', label: 'Vessel' },
    { name: 'voyage_number', label: 'Voyage' },
    { name: 'shipping_line', label: 'Shipping line' },
    { name: 'port_of_loading', label: 'Port of loading' },
    { name: 'eta', label: 'ETA', format: 'date' },
    { name: 'ata', label: 'ATA', format: 'date' },
    { name: 'bls_count', label: 'BLs', sortable: false },
];
const fields = computed(() => [
    { name: 'vessel_name', label: 'Vessel name', required: true, placeholder: 'e.g. MSC Daniela' },
    { name: 'voyage_number', label: 'Voyage number', required: true, placeholder: 'e.g. NX548R' },
    { name: 'shipping_line_id', type: 'select', label: 'Shipping line', placeholder: 'Select shipping line', options: shippingLines.value },
    { name: 'port_of_loading', label: 'Port of loading', placeholder: 'e.g. Shanghai' },
    { name: 'eta', type: 'date', label: 'ETA (expected arrival at Mombasa)' },
    { name: 'ata', type: 'date', label: 'ATA (actual arrival)', helper: 'Leave blank until the vessel arrives.' },
]);

const editing = ref(null);
const editOpen = computed({ get: () => editing.value !== null, set: (open) => { if (!open) editing.value = null; } });
const actions = [{ label: 'Edit', kind: 'edit', handler: (row) => { editing.value = row; }, permission: 'voyages.update' }];
</script>

<template>
    <section class="space-y-5">
        <PageHeading title="Voyages"
            description="Record when a vessel is expected in Mombasa and when it arrives. Linked bills of lading use these dates by default.">
            <ShDialogForm
                v-if="userStore.isAllowedTo('voyages.create')"
                title="New voyage"
                action="admin/voyages:create"
                :fields="fields"
                submit-label="Add voyage"
                success-message="Voyage added"
                btn-class="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary transition hover:bg-primary-hover"
                @success="reload"
            >
                <template #trigger><Plus :size="18" /> New voyage</template>
            </ShDialogForm>
        </PageHeading>
        <div class="rounded-[1.5rem] border border-line bg-surface p-4 sm:p-6">
            <ShTable ref="table" endpoint="admin/voyages:list" :columns="columns" search-placeholder="Search vessel, voyage, line or port" sort-by="voyages.eta" sort-method="desc" empty-message="No voyages yet." :cache="false">
<template #actions="{ row }"><RowActions :row="row" :actions="actions" :reload="() => table?.reload()" /></template>
</ShTable>
        </div>
        <ShDialogForm v-model:open="editOpen" title="Edit voyage" action="admin/voyages:update" :fields="fields" :current-data="editing" submit-label="Save changes" success-message="Voyage updated" @success="reload" />
    </section>
</template>
