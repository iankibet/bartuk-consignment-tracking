<script setup>
import { useUserStore } from '@iankibetsh/sh-core';
import { ShDialogForm } from '@iankibetsh/sh-tailwind';
import { ChevronDown, Plus } from '@lucide/vue';
import { defineComponent, h, ref, shallowRef, watch } from 'vue';
import BlClientInput from './BlClientInput.vue';
import BlDestinationInput from './BlDestinationInput.vue';

const props = defineProps({
    fields: { type: Array, required: true },
    options: { type: Object, required: true },
});
const emit = defineEmits(['success']);
const userStore = useUserStore();

const freeDays = ['remarshalling_free_days', 'storage_free_days'];
const details = ['voyage_id', 'shipping_line_id', 'allocated_at', 'eta_override', ...freeDays, 'notes'];

const showDetails = ref(false);
const formFields = shallowRef([]);
const addedClients = new Map();
const addedDestinations = new Map();
let draft = {};
let lineFromVoyage = false;
const freeDayOverrides = new Set();

const DetailsToggle = defineComponent({
    inheritAttrs: false,
    setup: () => () => h('button', {
        type: 'button',
        class: 'inline-flex items-center gap-2 text-sm font-semibold text-primary-strong hover:underline',
        'aria-expanded': showDetails.value,
        onClick: () => { showDetails.value = !showDetails.value; },
    }, [
        h(ChevronDown, { size: 16, class: showDetails.value ? 'rotate-180' : '', 'aria-hidden': 'true' }),
        'More details',
    ]),
});

const findVoyage = (id) => props.options.voyages.find((voyage) => voyage.id === Number(id));
const lineOptions = () => {
    const lines = props.options.shipping_lines;
    const voyageLine = findVoyage(draft.voyage_id)?.shipping_line;
    // Older voyages can still belong to an inactive shipping line.
    return voyageLine && !lines.some((line) => line.id === voyageLine.id) ? [...lines, voyageLine] : lines;
};

function clientOptions() {
    const clients = props.options.clients;
    if (!addedClients.size) return clients;

    const options = new Map(clients.map((client) => [client.id, client]));
    for (const [id, client] of addedClients) {
        if (!options.has(id)) options.set(id, client);
    }
    return [...options.values()].sort((a, b) => a.name.localeCompare(b.name));
}

function addClientOption({ id, name }) {
    addedClients.set(id, { id, name });
    refreshFields();
}

function addDestinationOption({ id, name }) {
    addedDestinations.set(id, { id, name });
    refreshFields();
}

function refreshFields() {
    const schema = new Map(props.fields.map((field) => [field.name, field]));
    const field = (name, overrides = {}) => ({ ...schema.get(name), value: draft[name] ?? schema.get(name).value, ...overrides });
    const clients = clientOptions();
    const locations = new Map((props.options.delivery_locations ?? []).map((location) => [location.id, location]));
    for (const [id, location] of addedDestinations) locations.set(id, location);
    const destinations = [...locations.values()].sort((a, b) => a.name.localeCompare(b.name));
    formFields.value = [
        field('bl_number'),
        field('client_id', { component: BlClientInput, options: clients, props: { onClientCreated: addClientOption } }),
        field('delivery_location_id', {
            component: BlDestinationInput,
            required: true,
            options: destinations,
            props: { onDestinationCreated: addDestinationOption },
            disabled: !destinations.length,
            helper: !destinations.length && !userStore.isAllowedTo('transport_locations.manage')
                ? 'Ask someone with access to Transport Locations to add a delivery site.' : '',
        }),
        field('bl_category_id', { required: true }),
        field('mode'),
        { name: 'more_details', label: false, component: DetailsToggle },
        ...details.map((name) => {
            // Keep optional values in the payload when the section is collapsed.
            if (!showDetails.value) return { name, type: 'hidden', value: draft[name] };
            if (name === 'voyage_id') {
                return field(name, { options: [{ value: '', label: 'No voyage' }, ...props.options.voyages] });
            }
            if (name === 'shipping_line_id') {
                return field(name, { options: [{ value: '', label: 'No shipping line' }, ...lineOptions()] });
            }
            return field(name);
        }),
    ];
}

watch([() => props.fields, showDetails], refreshFields, { immediate: true });

function applyFreeDays(line) {
    for (const name of freeDays) {
        if (!freeDayOverrides.has(name)) draft[name] = line?.default_free_days ?? null;
    }
}

function onFieldChanged(name, value, data) {
    draft = { ...draft, ...data, [name]: value };

    if (freeDays.includes(name)) {
        freeDayOverrides.add(name);
    } else if (name === 'voyage_id') {
        const line = findVoyage(value)?.shipping_line;
        if (line || lineFromVoyage) {
            draft.shipping_line_id = line?.id ?? '';
            applyFreeDays(line);
            lineFromVoyage = Boolean(line);
        }
        refreshFields();
    } else if (name === 'shipping_line_id') {
        lineFromVoyage = false;
        applyFreeDays(lineOptions().find((line) => line.id === Number(value)));
        refreshFields();
    }
}

function revealInvalidDetails(error) {
    const errors = error.response?.data?.errors;
    if (error.response?.status === 422 && details.some((name) => errors?.[name])) {
        showDetails.value = true;
    }
}

function reset() {
    draft = {};
    lineFromVoyage = false;
    freeDayOverrides.clear();
    showDetails.value = false;
    refreshFields();
}
</script>

<template>
    <ShDialogForm
        title="New BL"
        action="ops/bls:create"
        :fields="formFields"
        submit-label="Add BL"
        success-message="BL added"
        btn-class="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary transition hover:bg-primary-hover"
        @field-changed="onFieldChanged"
        @error="revealInvalidDetails"
        @closed="reset"
        @success="emit('success', $event)"
    >
        <template #trigger><Plus :size="18" /> New BL</template>
    </ShDialogForm>
</template>
