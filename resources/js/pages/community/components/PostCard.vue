<script setup>
import { plural, postTypes, timeAgo } from '@/lib/community';
import { CheckCircle2, EyeOff, Lock, MessageCircle, Paperclip, Pin } from '@lucide/vue';
import PostTypeBadge from '@/components/community/PostTypeBadge.vue';
import VoteButton from './VoteButton.vue';

// One post in a feed. The title is the link; the vote button works in place.
defineProps({
    post: { type: Object, required: true },
    showSpace: { type: Boolean, default: true },
});
defineEmits(['tag']);
</script>

<template>
    <article class="rounded-2xl border border-line bg-surface p-5 transition hover:border-primary/40">
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-fg-subtle">
            <PostTypeBadge :type="post.type" />
            <span v-if="post.pinned" class="inline-flex items-center gap-1 font-semibold text-fg-muted"><Pin :size="12" /> Pinned</span>
            <span v-if="post.locked" class="inline-flex items-center gap-1"><Lock :size="12" /> Locked</span>
            <span v-if="post.hidden" class="inline-flex items-center gap-1 rounded-md bg-amber-500/10 px-1.5 py-0.5 font-semibold text-amber-800 dark:text-amber-200"><EyeOff :size="12" /> Hidden</span>
            <template v-if="showSpace">
                <RouterLink :to="`/community/spaces/${post.space.slug}`" class="font-semibold text-fg-muted hover:text-primary-strong">{{ post.space.name }}</RouterLink>
                <span aria-hidden="true">·</span>
            </template>
            <span>@{{ post.author }}</span>
            <span aria-hidden="true">·</span>
            <time :datetime="post.created_at" :title="new Date(post.created_at).toLocaleString()">{{ timeAgo(post.created_at) }}</time>
        </div>

        <RouterLink :to="`/community/posts/${post.id}`" class="group mt-2 block">
            <h3 class="text-lg font-semibold leading-snug text-fg group-hover:text-primary-strong group-hover:underline">{{ post.title }}</h3>
            <p v-if="post.excerpt" class="mt-1.5 line-clamp-2 text-sm leading-6 text-fg-muted">{{ post.excerpt }}</p>
        </RouterLink>

        <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2">
            <VoteButton type="post" :item="post" />
            <RouterLink :to="`/community/posts/${post.id}`" class="inline-flex items-center gap-1.5 text-sm font-medium" :class="post.answered ? 'text-emerald-700 dark:text-emerald-300' : 'text-fg-muted hover:text-fg'">
                <CheckCircle2 v-if="post.answered" :size="15" />
                <MessageCircle v-else :size="15" />
                {{ plural(post.answers_count, postTypes[post.type]?.reply ?? 'reply') }}<span v-if="post.answered" class="sr-only">, answered</span>
            </RouterLink>
            <span v-if="post.files_count" class="inline-flex items-center gap-1 text-sm text-fg-subtle" :title="`${post.files_count} attached`"><Paperclip :size="14" /> {{ post.files_count }}</span>
            <span class="flex flex-wrap gap-1.5">
                <button v-for="tag in post.tags" :key="tag.slug" type="button" class="rounded-md bg-muted px-2 py-0.5 text-xs font-medium text-fg-muted hover:text-fg" @click="$emit('tag', tag)">#{{ tag.name }}</button>
            </span>
        </div>
    </article>
</template>
