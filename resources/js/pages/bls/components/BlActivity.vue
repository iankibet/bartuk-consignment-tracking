<script setup>
const props = defineProps({
    statuses: { type: Array, required: true },
    events: { type: Array, required: true },
});

const fmtDate = (d) => (d ? new Date(`${String(d).slice(0, 10)}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
const fmtDateTime = (d) => (d ? new Date(d).toLocaleString(undefined, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '—');
const statusLabel = (value) => props.statuses.find((s) => s.value === value)?.label ?? value;
const AUTHORITIES = { kra_customs: 'KRA Customs', kebs: 'KEBS', kephis: 'KEPHIS', ppb: 'Pharmacy & Poisons Board', port_health: 'Port Health', kpa: 'KPA', other: 'Other authority' };
const KPA = { not_assessed: 'not assessed', assessed: 'assessed, unpaid', partially_paid: 'partly paid', paid: 'paid' };
// one line per history event, whatever changed
const describe = (event) => {
    switch (event.field) {
        case 'status': return statusLabel(event.to_value);
        case 'authority_release': return event.to_value
            ? `${AUTHORITIES[event.from_value] ?? event.from_value} released (${fmtDate(event.to_value)})`
            : `${AUTHORITIES[event.from_value] ?? event.from_value} release cleared`;
        case 'released_at': return event.to_value ? 'Released by all authorities' : 'No longer fully released';
        case 'kpa_charges_status': return `KPA charges ${KPA[event.to_value] ?? event.to_value}`;
        case 'issue_raised': return `${event.from_value === 'hold' ? 'Hold' : 'Issue'} raised: ${event.to_value}`;
        case 'issue_resolved': return `Resolved: ${event.to_value}`;
        case 'issue_reopened': return `Reopened: ${event.to_value}`;
        case 'document_uploaded': return `${event.from_value} uploaded (${event.to_value})`;
        case 'document_deleted': return `${event.from_value} deleted (${event.to_value})`;
        case 'document_receipt_recorded': return `${event.from_value} received (no file attached)`;
        case 'document_receipt_removed': return `Receipt removed for ${event.from_value}`;
        case 'document_requested': return `Asked the client for: ${event.to_value}`;
        case 'document_request_cancelled': return `Request cancelled: ${event.to_value}`;
        default: return `${event.field}: ${event.to_value ?? '—'}`;
    }
};
</script>

<template>
    <aside aria-labelledby="bl-activity-heading" class="rounded-[1.5rem] border border-line bg-surface p-6">
        <h2 id="bl-activity-heading" class="font-semibold text-fg">Activity</h2>
        <ol v-if="events.length" class="mt-4 space-y-4 border-l border-line pl-5">
            <li v-for="event in events" :key="event.id" class="relative">
                <span class="absolute -left-[1.6rem] top-1 size-2.5 rounded-full bg-primary" />
                <p class="wrap-anywhere text-sm font-semibold text-fg">{{ describe(event) }}</p>
                <p class="text-xs text-fg-subtle">{{ fmtDateTime(event.occurred_at) }}<template v-if="event.recorder"> · {{ event.recorder.name }}</template></p>
                <p v-if="event.remarks" class="mt-1 wrap-anywhere text-sm text-fg-muted">{{ event.remarks }}</p>
            </li>
        </ol>
        <p v-else class="mt-4 text-sm text-fg-muted">No activity yet.</p>
    </aside>
</template>
