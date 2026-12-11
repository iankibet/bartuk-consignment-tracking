<script setup>
import { ShSpinner } from '@iankibetsh/sh-tailwind';
import { ref, watch } from 'vue';

const props = defineProps({
    loading: Boolean,
    label: { type: String, required: true },
});
const visible = ref(false);

watch(() => props.loading, (loading, _, onCleanup) => {
    visible.value = false;
    if (!loading) return;

    const timer = window.setTimeout(() => { visible.value = true; }, 200);
    onCleanup(() => window.clearTimeout(timer));
}, { immediate: true });
</script>

<template>
    <div v-if="loading && visible" role="status" class="flex items-center justify-center gap-2 rounded-xl bg-muted px-4 py-5 text-sm text-fg-muted">
        <ShSpinner class="size-4 shrink-0 motion-reduce:animate-none" aria-hidden="true" />
        <span>{{ label }}</span>
    </div>
</template>
