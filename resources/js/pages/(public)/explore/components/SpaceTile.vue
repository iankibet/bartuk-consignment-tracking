<script setup>
import { accessModes, membersLabel } from '@/lib/community';
import { Eye, Lock } from '@lucide/vue';

// A space in the public directory. Private spaces show who they're for, not their posts.
defineProps({ space: { type: Object, required: true } });
</script>

<template>
    <RouterLink :to="`/explore/spaces/${space.slug}`" class="flex h-full flex-col rounded-2xl border border-line bg-surface p-5 transition hover:border-primary/40">
        <div class="flex items-start gap-3">
            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-primary-soft text-lg font-bold text-primary-strong">{{ space.name.charAt(0).toUpperCase() }}</span>
            <div class="min-w-0">
                <h3 class="font-semibold text-fg">{{ space.name }}</h3>
                <p class="mt-0.5 text-xs text-fg-subtle">{{ membersLabel(space.members_count) }}<template v-if="space.public"> · {{ space.posts_count }} {{ space.posts_count === 1 ? 'post' : 'posts' }}</template></p>
            </div>
        </div>
        <p v-if="space.description" class="mt-3 line-clamp-3 flex-1 text-sm leading-6 text-fg-muted">{{ space.description }}</p>
        <p class="mt-4 flex flex-wrap items-center gap-2 text-xs font-semibold">
            <span v-if="space.public" class="inline-flex items-center gap-1 rounded-md bg-emerald-500/10 px-2 py-0.5 text-emerald-700 dark:text-emerald-300"><Eye :size="12" /> Open to read</span>
            <span v-else class="inline-flex items-center gap-1 rounded-md bg-muted px-2 py-0.5 text-fg-muted"><Lock :size="12" /> Members only</span>
            <span class="inline-flex items-center gap-1 text-fg-subtle"><component :is="accessModes[space.access]?.icon" :size="12" /> {{ accessModes[space.access]?.label }}</span>
        </p>
    </RouterLink>
</template>
