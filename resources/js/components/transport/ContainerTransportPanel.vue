<script setup>
import { shApis, useUserStore } from '@iankibetsh/sh-core';
import { ShConfirmAction, ShDialogForm } from '@iankibetsh/sh-tailwind';
import { ArrowRight, CircleAlert, CircleCheck } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import DelayedLoadingIndicator from '@/components/DelayedLoadingIndicator.vue';
import { formatTransportTime } from '@/lib/transportTime';

const props = defineProps({ containerId: { type: Number, required: true } });
const emit = defineEmits(['changed', 'navigate']);
const user = useUserStore();
const canManage = computed(() => user.isAllowedTo('container_transport.manage'));
const canUploadInterchange = computed(() => canManage.value && user.isAllowedTo('documents.upload'));
const detail = ref(null);
const failed = ref(false);
const form = ref(null);
const formError = ref(null);
const formOpen = computed({ get: () => Boolean(form.value), set: (open) => { if (!open) form.value = null; } });

let requestNumber = 0;
const load = async () => {
    const id = props.containerId;
    const request = ++requestNumber;
    failed.value = false;
    if (!id) return;

    try {
        const { data } = await shApis.doPost('ops/container-transport:details', { params: [id] });
        if (request === requestNumber) detail.value = data;
    } catch {
        if (request === requestNumber) failed.value = true;
    }
};
watch(form, () => { formError.value = null; });
watch(() => props.containerId, () => {
    detail.value = null;
    form.value = null;
    load();
}, { immediate: true });

const openMovement = computed(() => detail.value?.movements.find((movement) => movement.id === detail.value.open_id));
const delivered = computed(() => detail.value?.returning_empty && !openMovement.value);
const blockers = computed(() => detail.value?.blockers ?? {});
const finished = computed(() => blockers.value.finished);
const lastArrival = computed(() => detail.value?.movements.find((movement) => movement.state === 'arrived'));
const atYard = computed(() => !openMovement.value && !detail.value?.returning_empty && !finished.value && lastArrival.value?.purpose === 'yard_transfer');
const assignLabel = computed(() => {
    if (delivered.value) return 'Assign truck for empty return';
    return atYard.value ? 'Assign truck for onward transport' : 'Assign truck';
});
const updateLabel = computed(() => openMovement.value?.purpose === 'empty_return' ? 'Update empty return' : 'Update trip');
const arrivalLabel = computed(() => ({
    delivery: 'Confirm delivery',
    empty_return: 'Confirm empty return',
    yard_transfer: 'Confirm yard arrival',
}[openMovement.value?.purpose] ?? 'Confirm arrival'));
const blLink = (tab) => ({ path: `/bls/${detail.value.bl_id}`, query: { tab } });
const canViewBl = computed(() => user.isAllowedTo('bls.view'));
const canViewClearance = computed(() => canViewBl.value && user.isAllowedTo('clearance.view'));
const canViewContainers = computed(() => canViewBl.value && user.isAllowedTo('containers.list'));

const pending = computed(() => {
    if (!detail.value || finished.value || openMovement.value?.state === 'in_transit') return [];

    const items = [];
    if (blockers.value.pickup_status) {
        items.push({
            label: 'Container at pickup',
            reasons: [blockers.value.pickup_status],
            to: canViewContainers.value ? blLink('containers') : null,
            action: 'Open BL containers',
        });
    }

    const clearance = ['pickup_location', 'release', 'kpa', 'hold'].map((key) => blockers.value[key]).filter(Boolean);
    if (clearance.length) {
        items.push({
            label: 'BL clearance',
            reasons: clearance,
            to: canViewClearance.value ? blLink('clearance') : null,
            action: 'Open BL clearance',
        });
    }
    if (!canManage.value || openMovement.value) return items;

    if (!detail.value.trucks.length) {
        items.push({
            label: 'Truck',
            reasons: ['Add an active truck to assign to this container.'],
            to: user.isAllowedTo('trucks.list') ? '/transport/trucks' : null,
            action: 'Open trucks',
        });
    }
    const missingLocations = [];
    if (!detail.value.pickups.length && !blockers.value.pickup_location) {
        missingLocations.push(detail.value.pickup_type === 'Port'
            ? 'Add Mombasa port as a Port pickup location.'
            : `Add a pickup location of type ${detail.value.pickup_type}.`);
    }
    if (!detail.value.destinations.length) {
        missingLocations.push(detail.value.returning_empty
            ? 'Add an empty-return depot at a different location from the pickup site.'
            : 'Add a storage yard or a delivery site.');
    }
    if (missingLocations.length) {
        const addPort = !detail.value.pickups.length && detail.value.pickup_type === 'Port'
            && user.isAllowedTo('transport_locations.manage');
        items.push({
            label: 'Transport locations',
            reasons: missingLocations,
            to: user.isAllowedTo('transport_locations.list')
                ? { path: '/transport/locations', query: addPort ? { add: 'mombasa-port' } : {} }
                : null,
            action: addPort ? 'Add Mombasa port' : 'Open locations',
        });
    }
    return items;
});

const btn = 'rounded-lg border border-line px-3 py-2 text-sm font-semibold text-fg hover:bg-muted';
const primaryBtn = 'rounded-lg bg-primary px-3 py-2 text-sm font-semibold text-on-primary hover:bg-primary-hover';
const states = { assigned: 'Assigned', in_transit: 'On the road', arrived: 'Arrived', cancelled: 'Cancelled' };
const select = (name, label, options) => ({ name, label, options, type: 'select', required: true });
const etaFields = [
    { name: 'eta_at', type: 'date', withTime: true, label: 'Expected arrival (EAT)' },
    { name: 'dispatch_note', type: 'textarea', label: 'Dispatch note', rows: 2, helper: 'Visible to staff with transport access.' },
];
const departureField = {
    name: 'departed_at', type: 'date', withTime: true, label: 'Actual departure (EAT)',
    helper: 'Fill this in if the truck has already left.',
};
const interchangeField = {
    name: 'file', type: 'file', label: 'Interchange file',
    accept: '.pdf,.jpg,.jpeg,.png,.heic,.doc,.docx,.xls,.xlsx,.csv,.txt',
    helper: 'Up to 20 MB. You can attach it after recording the return.',
};
const fields = computed(() => {
    if (form.value?.action === 'uploadInterchange') {
        return [{ ...interchangeField, required: true, helper: 'Up to 20 MB.' }];
    }
    if (form.value?.action === 'arrive') {
        const time = { name: 'occurred_at', type: 'date', withTime: true, label: 'Actual time (EAT)', helper: 'Leave blank to record the current time.' };
        const emptyReturn = form.value.movement?.purpose === 'empty_return';
        return canUploadInterchange.value && emptyReturn ? [time, interchangeField] : [time];
    }
    if (form.value?.movement?.state === 'in_transit') return etaFields;
    if (form.value?.movement?.loaded_at) return [departureField, ...etaFields];

    const trucks = detail.value?.trucks ?? [];
    const pickups = detail.value?.pickups ?? [];
    const purposeLabels = Object.fromEntries((detail.value?.purposes ?? []).map(({ value, label }) => [value, label]));
    const destinations = (detail.value?.destinations ?? []).flatMap((site) => site.purposes.map((purpose) => ({
        value: `${site.id}:${purpose}`,
        label: `${site.name} · ${purposeLabels[purpose]}`,
    })));
    return [
        select('truck_id', 'Truck', trucks.map((truck) => ({ value: truck.id, label: `${truck.registration} · ${truck.transporter}` }))),
        select('origin_id', 'Pickup', pickups),
        select('destination_id', detail.value?.returning_empty ? 'Empty-return depot' : 'Destination', destinations),
        { name: 'driver', label: 'Driver' },
        ...(form.value?.action === 'assign' ? [departureField] : []),
        ...etaFields,
    ];
});
const formTitle = computed(() => ({
    assign: assignLabel.value,
    update: updateLabel.value,
    arrive: arrivalLabel.value,
    uploadInterchange: 'Upload interchange',
}[form.value?.action]));
const currentData = computed(() => {
    if (form.value?.action === 'assign') {
        return {
            truck_id: detail.value?.return_truck_id,
            origin_id: detail.value?.pickup_id,
            destination_id: detail.value?.destination_id ? `${detail.value.destination_id}:delivery` : null,
        };
    }
    if (form.value?.action !== 'update') return {};
    const movement = form.value.movement;
    return { ...movement, departed_at: null, destination_id: `${movement.destination_id}:${movement.purpose}`, eta_at: movement.eta_local };
});
const payload = (data) => {
    formError.value = null;
    const request = { ...data, container_id: props.containerId, id: form.value?.movement?.id };
    if (form.value?.action === 'assign') request.ready = true;
    if (form.value?.action === 'arrive') request.confirm = '1';
    if (data.destination_id) {
        const [id, purpose] = String(data.destination_id).split(':');
        request.destination_id = id;
        request.purpose = purpose;
    }
    return request;
};
const captureFormError = (error) => {
    const response = error.response;
    if (response?.status !== 422) return;
    const visibleFields = fields.value.map((field) => field.name);
    const unbound = Object.entries(response.data?.errors ?? {}).find(([key]) => !visibleFields.includes(key));
    formError.value = unbound?.[1]?.[0] ?? (Object.keys(response.data?.errors ?? {}).length ? null : response.data?.message);
};
const changed = () => {
    form.value = null;
    load();
    emit('changed');
};
</script>

<template>
    <p v-if="failed" class="text-sm text-fg-muted">Transport details could not be loaded. <button type="button" class="font-semibold text-primary-strong" @click="load">Retry</button></p>
    <DelayedLoadingIndicator v-else-if="!detail" loading label="Loading transport details…" />
    <div v-else class="space-y-4">
        <div v-if="delivered || atYard" class="space-y-1 rounded-xl border border-line bg-surface px-4 py-3">
            <p class="font-semibold text-fg">{{ delivered ? 'Empty return' : `At storage yard · ${lastArrival.destination.name}` }}</p>
            <p class="text-sm text-fg-muted">
                {{ delivered ? 'Delivery is complete. Assign a truck and choose the empty-return depot.' : 'Arrange onward transport. Empty return starts after delivery is confirmed.' }}
            </p>
        </div>
        <section v-if="pending.length" aria-label="Transport blockers" class="overflow-hidden rounded-xl border border-line bg-surface">
            <div class="flex items-center gap-2 border-b border-line bg-muted px-4 py-3">
                <CircleAlert :size="18" class="shrink-0 text-amber-700 dark:text-amber-300" aria-hidden="true" />
                <p class="font-semibold text-fg">{{ delivered ? 'Before assigning an empty return' : openMovement ? 'Before dispatch' : 'Before you can assign a truck' }}</p>
            </div>
            <ul class="divide-y divide-line">
                <li v-for="item in pending" :key="item.label" class="flex flex-wrap items-start justify-between gap-x-3 gap-y-2 px-4 py-3">
                    <div class="min-w-48 flex-1">
                        <p class="text-sm font-semibold text-fg">{{ item.label }}</p>
                        <p v-for="reason in item.reasons" :key="reason" class="mt-1 text-sm text-fg-muted">{{ reason }}</p>
                    </div>
                    <RouterLink v-if="item.to" :to="item.to" class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-sm font-semibold text-primary-strong hover:bg-primary-soft"
                        @click.exact="emit('navigate')">
                        {{ item.action }} <ArrowRight :size="15" aria-hidden="true" />
                    </RouterLink>
                </li>
            </ul>
        </section>
        <div v-else-if="detail.empty_handover" class="rounded-xl border border-line bg-surface px-4 py-3">
            <p class="inline-flex items-center gap-2 font-semibold text-fg">
                <CircleCheck :size="18" class="text-emerald-700 dark:text-emerald-300" aria-hidden="true" />
                {{ detail.empty_handover.to_value }}
            </p>
            <p class="text-sm text-fg-muted">{{ formatTransportTime(detail.empty_handover.occurred_at) }}</p>
        </div>
        <div v-if="detail.empty_returned || detail.interchange_file" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line p-3">
            <p v-if="detail.interchange_file" class="text-sm text-fg">
                Interchange attached · {{ detail.interchange_file.original_name }}
            </p>
            <p v-else class="text-sm font-semibold text-fg">Empty returned · Interchange pending</p>
            <button v-if="!detail.interchange_file && canUploadInterchange" type="button" :class="primaryBtn"
                @click="form = { action: 'uploadInterchange' }">Upload interchange</button>
        </div>

        <div v-if="canManage" class="flex flex-wrap items-center gap-2">
            <template v-if="openMovement">
                <button v-if="openMovement.loaded_at || !pending.length" type="button" :class="primaryBtn"
                    @click="form = { action: 'arrive', movement: openMovement }">{{ arrivalLabel }}</button>
                <button type="button" :class="btn" @click="form = { action: 'update', movement: openMovement }">{{ updateLabel }}</button>
                <ShConfirmAction v-if="openMovement.state === 'assigned' && !openMovement.loaded_at" url="ops/container-transport:cancel" :data="{ id: openMovement.id }"
                    title="Cancel this assignment?" :btn-class="btn" @success="changed">Cancel assignment</ShConfirmAction>
            </template>
            <button v-else-if="!pending.length && !finished" type="button" :class="primaryBtn" @click="form = { action: 'assign' }">{{ assignLabel }}</button>
        </div>

        <p v-if="!detail.movements.length && !canManage && !pending.length && !finished" class="text-sm text-fg-muted">No movements recorded.</p>
        <ol v-if="detail.movements.length" class="space-y-3">
            <li v-for="movement in detail.movements" :key="movement.id" class="space-y-1 rounded-xl border border-line p-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="font-semibold text-fg">{{ movement.purpose_label ?? 'Transport' }}</p>
                    <span class="rounded-full bg-muted px-2 py-1 text-xs font-semibold text-fg-muted">{{ movement.state === 'assigned' && movement.loaded_at ? 'Ready for transport' : states[movement.state] }}</span>
                </div>
                <p class="text-sm text-fg">{{ movement.origin.name }} → {{ movement.destination.name }}</p>
                <p class="text-sm text-fg-muted">{{ movement.truck.registration }} · {{ movement.truck.transporter }}<template v-if="movement.driver"> · {{ movement.driver }}</template></p>
                <p class="text-sm text-fg-muted">Assigned {{ formatTransportTime(movement.created_at) }}</p>
                <p v-if="movement.cancelled_at" class="text-sm text-fg-muted">Cancelled {{ formatTransportTime(movement.cancelled_at) }}</p>
                <p v-if="movement.loaded_at" class="text-sm text-fg-muted">Loaded {{ formatTransportTime(movement.loaded_at) }}</p>
                <p v-if="movement.departed_at" class="text-sm text-fg-muted">Departed {{ formatTransportTime(movement.departed_at) }}</p>
                <p v-if="movement.arrived_at" class="text-sm text-fg-muted">Arrived {{ formatTransportTime(movement.arrived_at) }}</p>
                <p v-else-if="movement.eta_at && !movement.cancelled_at" class="text-sm text-fg-muted">ETA {{ formatTransportTime(movement.eta_at) }}</p>
                <p v-if="movement.dispatch_note" class="whitespace-pre-wrap text-sm text-fg-muted">{{ movement.dispatch_note }}</p>
            </li>
        </ol>
    </div>

    <ShDialogForm v-if="form" :key="form.action" v-model:open="formOpen" :title="formTitle"
        :action="`ops/container-transport:${form.action}`" :fields="fields" :current-data="currentData"
        :pre-submit="payload" :submit-label="formTitle" @error="captureFormError" @success="changed">
        <p v-if="form?.action === 'assign'" class="text-sm text-fg-muted">
            {{ delivered ? 'Select the truck and depot receiving the empty container.' : 'Save once the container is loaded on the truck and ready for transport.' }}
        </p>
        <p v-if="formError" role="alert" class="text-sm text-red-700 dark:text-red-300">{{ formError }}</p>
    </ShDialogForm>
</template>
