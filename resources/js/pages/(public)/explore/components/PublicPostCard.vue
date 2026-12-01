<script setup>
import PostTypeBadge from '@/components/community/PostTypeBadge.vue';
import { plural, postTypes, timeAgo } from '@/lib/community';
import { CheckCircle2, MessageCircle, Paperclip, Pin, ThumbsUp } from '@lucide/vue';

// A conversation card for visitors: read-only (no voting), links to the public post page.
defineProps({ post: { type: Object, required: true }, showSpace: { type: Boolean, default: true } });
</script>

<template>
    <article class="rounded-2xl border border-line bg-surface p-5 transition hover:border-primary/40">
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-fg-subtle">
            <PostTypeBadge :type="post.type" />
            <RouterLink v-if="showSpace" :to="`/explore/spaces/${post.space.slug}`" class="font-semibold text-fg-muted hover:text-fg">{{ post.space.name }}</RouterLink>
            <span v-if="post.pinned" class="inline-flex items-center gap-1 font-semibold text-fg-muted"><Pin :size="12" /> Pinned</span>
            <span>@{{ post.author }} · {{ timeAgo(post.last_activity_at ?? post.created_at) }}</span>
        </div>
        <h3 class="mt-2 text-lg font-semibold leading-snug text-fg">
            <RouterLink :to="`/explore/posts/${post.id}`" class="hover:text-primary-strong">{{ post.title }}</RouterLink>
        </h3>
        <p v-if="post.excerpt" class="mt-1.5 line-clamp-2 text-sm leading-6 text-fg-muted">{{ post.excerpt }}</p>
        <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-fg-subtle">
            <span class="inline-flex items-center gap-1.5"><ThumbsUp :size="14" /> {{ post.score }}</span>
            <span class="inline-flex items-center gap-1.5" :class="post.answered ? 'text-emerald-700 dark:text-emerald-300' : ''">
                <component :is="post.answered ? CheckCircle2 : MessageCircle" :size="14" />
                {{ plural(post.answers_count, postTypes[post.type]?.reply ?? 'reply') }}
            </span>
            <span v-if="post.files_count" class="inline-flex items-center gap-1"><Paperclip :size="14" /> {{ post.files_count }}</span>
            <span v-for="tag in post.tags" :key="tag.slug" class="rounded-md bg-muted px-2 py-0.5 text-xs font-medium text-fg-muted">#{{ tag.name }}</span>
        </div>
    </article>
</template>
