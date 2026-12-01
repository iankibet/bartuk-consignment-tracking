<script setup>
import { EyeOff } from '@lucide/vue';

// Shown on hidden items, which only their author and moderators receive.
defineProps({ reason: { type: String, default: null }, compact: { type: Boolean, default: false } });
</script>

<template>
    <p class="flex items-start gap-1.5 rounded-lg bg-amber-500/10 text-amber-800 dark:text-amber-200" :class="compact ? 'px-2 py-1 text-xs' : 'mb-4 px-3 py-2 text-sm'">
        <EyeOff :size="compact ? 13 : 15" class="mt-0.5 shrink-0" />
        <span>Hidden from members by a moderator<template v-if="reason">: {{ reason }}</template></span>
    </p>
</template>
