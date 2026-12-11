<script setup>
import { formatTransportTime } from '@/lib/transportTime';

const props = defineProps({
    events: { type: Array, required: true },
    statusLabels: { type: Object, required: true },
});

const dateLabels = {
    discharged_at: 'Discharge date', railed_at: 'Railed date', arrived_icd_at: 'Arrival date', ready_for_loading_at: 'Ready date',
    loaded_at: 'Loaded date', delivered_at: 'Delivery date', empty_returned_at: 'Empty return date',
};
const fmtDate = (value) => value
    ? new Date(`${String(value).slice(0, 10)}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short' })
    : '—';
const describe = (event) => {
    if (event.field === 'status') return props.statusLabels[event.to_value] ?? event.to_value;
    if (event.field === 'transport') return event.to_value;

    return `${dateLabels[event.field] ?? event.field} changed: ${fmtDate(event.from_value)} → ${fmtDate(event.to_value)}`;
};
</script>

<template>
    <p v-if="!events.length" class="text-sm text-fg-muted">No history recorded for this container.</p>
    <ol v-else class="space-y-4 border-l border-line pl-5">
        <li v-for="event in events" :key="event.id" class="relative">
            <span class="absolute -left-[1.6rem] top-1 size-2.5 rounded-full bg-primary" />
            <p class="text-sm font-semibold text-fg">{{ describe(event) }}</p>
            <p class="text-xs text-fg-subtle">{{ formatTransportTime(event.occurred_at) }} EAT<template v-if="event.recorder"> · {{ event.recorder.name }}</template></p>
            <p v-if="event.remarks" class="mt-1 whitespace-pre-wrap text-sm text-fg-muted">{{ event.remarks }}</p>
        </li>
    </ol>
</template>
