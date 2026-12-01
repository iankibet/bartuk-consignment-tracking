<script setup>
import { joinTo, signInTo } from '@/lib/explore';
import { LogIn } from '@lucide/vue';

// "You need an account for this" panel. Both buttons return the visitor to `back`
// (a /community path) once they're signed in.
defineProps({
    title: { type: String, required: true },
    text: { type: String, default: '' },
    back: { type: String, required: true },
    icon: { type: Object, default: () => LogIn },
});
</script>

<template>
    <div class="rounded-2xl border border-line bg-surface p-6 text-center sm:p-8">
        <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-primary-soft text-primary-strong"><component :is="icon" :size="22" /></span>
        <h2 class="mt-4 text-lg font-semibold text-fg">{{ title }}</h2>
        <p v-if="text" class="mx-auto mt-1.5 max-w-md text-sm leading-6 text-fg-muted">{{ text }}</p>
        <div class="mt-5 flex flex-wrap justify-center gap-2">
            <RouterLink :to="joinTo(back)" class="rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary hover:bg-primary-hover">Create a free account</RouterLink>
            <RouterLink :to="signInTo(back)" class="rounded-xl border border-line px-4 py-2.5 text-sm font-semibold text-fg-muted hover:border-line-strong hover:text-fg">I already have one</RouterLink>
        </div>
    </div>
</template>
