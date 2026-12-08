<script setup>
import { Check } from '@lucide/vue';

defineProps({
    statuses: { type: Array, required: true },
    currentIndex: { type: Number, required: true },
});
</script>

<template>
    <section class="rounded-[1.5rem] border border-line bg-surface p-5 sm:p-6">
        <h2 class="font-semibold text-fg">Progress</h2>
        <ol class="mt-2 flex items-start overflow-x-auto pt-1 pb-2">
            <li v-for="(step, i) in statuses" :key="step.value" :aria-current="i === currentIndex ? 'step' : undefined" class="flex w-24 shrink-0 flex-col items-center text-center">
                <div class="flex w-full items-center">
                    <span class="h-0.5 flex-1" :class="i === 0 ? 'bg-transparent' : i <= currentIndex ? 'bg-primary' : 'bg-line'" />
                    <span
                        class="grid size-7 shrink-0 place-items-center rounded-full text-xs font-bold"
                        :class="i < currentIndex ? 'bg-primary text-on-primary' : i === currentIndex ? 'bg-primary text-on-primary ring-4 ring-primary/20' : 'border border-line bg-muted text-fg-subtle'"
                    >
                        <Check v-if="i < currentIndex" :size="14" />
                        <template v-else>{{ i + 1 }}</template>
                    </span>
                    <span class="h-0.5 flex-1" :class="i === statuses.length - 1 ? 'bg-transparent' : i < currentIndex ? 'bg-primary' : 'bg-line'" />
                </div>
                <span class="mt-2 px-1 text-xs leading-4" :class="i === currentIndex ? 'font-semibold text-fg' : 'text-fg-muted'">{{ step.label }}</span>
            </li>
        </ol>
    </section>
</template>
