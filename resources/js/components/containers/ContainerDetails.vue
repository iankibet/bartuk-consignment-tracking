<script setup>
import { shApis, useUserStore } from '@iankibetsh/sh-core';
import { ShDialogForm, ShTabs } from '@iankibetsh/sh-tailwind';
import { computed, ref, watch } from 'vue';
import DelayedLoadingIndicator from '@/components/DelayedLoadingIndicator.vue';
import ContainerTransportPanel from '@/components/transport/ContainerTransportPanel.vue';
import { containerStatusFields } from '@/lib/containerStatusFields';
import { formatTransportTime } from '@/lib/transportTime';
import ContainerHistory from './ContainerHistory.vue';

const props = defineProps({ id: { type: Number, default: null } });
const user = useUserStore();
const detail = ref(null);
const failed = ref(false);
const editing = ref(false);
const activeTab = ref('history');

let requestNumber = 0;
const load = async () => {
    const request = ++requestNumber;
    failed.value = false;
    try {
        const { data } = await shApis.doPost('ops/containers:get', { params: [props.id] });
        if (request === requestNumber) detail.value = data;
    } catch {
        if (request === requestNumber) failed.value = true;
    }
};
watch(() => props.id, (id) => {
    detail.value = null;
    editing.value = false;
    if (Number.isSafeInteger(id) && id > 0) load();
    else failed.value = true;
}, { immediate: true });

const container = computed(() => detail.value?.container);
const initialLoading = computed(() => !container.value && !failed.value);
const canTransport = computed(() => user.isAllowedTo('container_transport.list'));
const canUpdateTransport = computed(() => canTransport.value && user.isAllowedTo('container_transport.manage')
    && !['empty_returned', 'closed'].includes(container.value?.status));
const canChangeStatus = computed(() => user.isAllowedTo('containers.change_status') && detail.value?.available_statuses.length > 0);
const fields = computed(() => containerStatusFields(detail.value?.available_statuses ?? []));
const location = computed(() => {
    const box = container.value;
    if (box?.status === 'loaded' && !box.transport) return 'Departure unconfirmed';
    if (box?.location === 'CFS' && box.bl?.cfs_name) return box.bl.cfs_name;
    return box?.location;
});
const tabs = [
    { key: 'history', label: 'History' },
    { key: 'transport', label: 'Transport', permission: 'container_transport.list' },
];
const saved = () => {
    editing.value = false;
    load();
};
</script>

<template>
    <div class="space-y-5" :aria-busy="initialLoading">
        <p v-if="failed" role="alert" class="text-sm text-fg-muted">
            Container details could not be loaded.
            <button v-if="id > 0" type="button" class="font-semibold text-primary-strong" @click="load">Retry</button>
        </p>
        <DelayedLoadingIndicator :loading="initialLoading" label="Loading container details…" />

        <template v-if="container">
            <section class="space-y-4 rounded-xl border border-line bg-surface p-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="font-mono text-lg font-semibold text-fg">{{ container.container_number }}</h3>
                        <p v-if="container.bl?.client" class="text-sm text-fg-muted">{{ container.bl.client.name }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <RouterLink v-if="user.isAllowedTo('bls.view')" :to="`/bls/${container.bl_id}`"
                            class="rounded-lg border border-line px-3 py-2 text-sm font-semibold text-fg hover:bg-muted">View BL</RouterLink>
                        <button v-if="canChangeStatus" type="button" class="rounded-lg border border-line px-3 py-2 text-sm font-semibold text-fg hover:bg-muted"
                            @click="editing = true">Update status</button>
                        <button v-if="canUpdateTransport" type="button" class="rounded-lg bg-primary px-3 py-2 text-sm font-semibold text-on-primary hover:bg-primary-hover"
                            @click="activeTab = 'transport'">Manage transport</button>
                    </div>
                </div>
                <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm sm:grid-cols-3">
                    <div>
                        <dt class="text-fg-muted">Status</dt>
                        <dd class="font-semibold text-fg">{{ container.status_label }}</dd>
                    </div>
                    <div>
                        <dt class="text-fg-muted">Current location</dt>
                        <dd class="font-semibold text-fg">{{ location }}</dd>
                    </div>
                    <div>
                        <dt class="text-fg-muted">Bill of lading</dt>
                        <dd class="font-semibold text-fg">{{ container.bl?.bl_number }}</dd>
                    </div>
                    <div v-if="container.size_type">
                        <dt class="text-fg-muted">Size / type</dt>
                        <dd>{{ container.size_type }}</dd>
                    </div>
                    <div v-if="container.seal_number">
                        <dt class="text-fg-muted">Seal number</dt>
                        <dd>{{ container.seal_number }}</dd>
                    </div>
                    <div v-if="container.transport?.eta_at">
                        <dt class="text-fg-muted">ETA</dt>
                        <dd>{{ formatTransportTime(container.transport.eta_at) }} EAT</dd>
                    </div>
                </dl>
            </section>

            <ShTabs v-if="canTransport" v-model="activeTab" :tabs="tabs" lazy>
                <template #tab-history>
                    <ContainerHistory class="mt-4" :events="container.status_events" :status-labels="detail.status_labels" />
                </template>
                <template #tab-transport>
                    <div class="mt-4">
                        <ContainerTransportPanel :container-id="container.id" @changed="load" />
                    </div>
                </template>
            </ShTabs>
            <section v-else class="space-y-4">
                <h3 class="font-semibold text-fg">History</h3>
                <ContainerHistory :events="container.status_events" :status-labels="detail.status_labels" />
            </section>
        </template>

        <ShDialogForm v-if="editing" v-model:open="editing" title="Update container status" action="ops/containers:changeStatus"
            :fields="fields" :pre-submit="(data) => ({ ...data, id })" submit-label="Save status" success-message="Container status updated"
            @success="saved" />
    </div>
</template>
