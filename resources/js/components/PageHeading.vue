<script setup>
defineProps({
    title: { type: String, required: true },
    description: { type: String, required: true },
});
</script>

<template>
    <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold tracking-tight text-fg sm:text-3xl">{{ title }}</h1>
            <p class="mt-1 max-w-2xl text-sm leading-6 text-fg-muted">{{ description }}</p>
        </div>
        <div v-if="$slots.default" class="flex shrink-0 flex-wrap items-center gap-3">
            <slot />
        </div>
    </header>
</template>
