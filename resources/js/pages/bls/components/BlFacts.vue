<script setup>
defineProps({
    title: { type: String, required: true },
    items: { type: Array, required: true },
    notes: String,
});
</script>

<template>
    <section class="rounded-[1.5rem] border border-line bg-surface p-5 sm:p-6">
        <h2 class="font-semibold text-fg">{{ title }}</h2>
        <dl class="mt-4 grid gap-x-6 gap-y-4 sm:grid-cols-2">
            <div v-for="item in items" :key="item.label" class="min-w-0">
                <dt class="text-xs font-semibold uppercase tracking-wide text-fg-subtle">{{ item.label }}</dt>
                <dd class="mt-1 wrap-break-word text-sm text-fg">
                    {{ item.value ?? '—' }}
                    <span v-if="item.note" class="ml-1 text-xs text-fg-subtle">({{ item.note }})</span>
                </dd>
            </div>
        </dl>
        <div v-if="notes" class="mt-6 border-t border-line pt-4">
            <h3 class="text-xs font-semibold uppercase tracking-wide text-fg-subtle">Notes</h3>
            <p class="mt-1 whitespace-pre-line wrap-break-word text-sm text-fg">{{ notes }}</p>
        </div>
    </section>
</template>
