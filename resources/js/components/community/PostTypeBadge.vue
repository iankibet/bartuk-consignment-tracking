<script setup>
import { postTypes } from '@/lib/community';

defineProps({ type: { type: String, required: true } });
</script>

<template>
    <span class="inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-semibold" :class="postTypes[type]?.tone">
        <component :is="postTypes[type]?.icon" :size="12" /> {{ postTypes[type]?.label }}
    </span>
</template>
