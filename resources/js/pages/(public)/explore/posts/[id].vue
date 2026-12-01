<script setup>
import PostTypeBadge from '@/components/community/PostTypeBadge.vue';
import { plural, postTypes, timeAgo } from '@/lib/community';
import { setIndexable, signInTo } from '@/lib/explore';
import { shApis } from '@iankibetsh/sh-core';
import { ArrowLeft, CheckCircle2, LoaderCircle, Lock, MessageSquarePlus, Paperclip, Pin, ThumbsUp } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import JoinPanel from '../components/JoinPanel.vue';

definePage({ meta: { title: 'Post' } });

// Read-only thread for visitors. Posts outside public spaces come back
// `locked` with only their space, so we offer sign-in instead.
const route = useRoute();
const router = useRouter();
const result = ref(null);
const post = computed(() => result.value?.post);
const back = computed(() => `/community/posts/${route.params.id}`);
const reply = computed(() => postTypes[post.value?.type]?.reply ?? 'reply');

function setDescription(text) {
    let tag = document.querySelector('meta[name="description"]');
    if (!tag) {
        tag = document.createElement('meta');
        tag.name = 'description';
        document.head.appendChild(tag);
    }
    tag.content = text;
}

watch(() => route.params.id, async (id) => {
    result.value = null;
    try {
        const { data } = await shApis.doPost('community/public:post', { params: [Number(id)] });
        result.value = data;
        setIndexable(!data.locked && data.indexable);
        if (!data.locked) {
            document.title = `${data.post.title} · ${document.title.split(' · ').pop()}`;
            setDescription(data.post.excerpt);
        }
    } catch {
        router.replace('/explore');
    }
}, { immediate: true });

const filesNote = (count) => `${plural(count, 'file')} attached. Sign in to view.`;
</script>

<template>
    <div>
        <div v-if="!result" class="grid min-h-[20rem] place-items-center text-fg-muted"><LoaderCircle :size="28" class="animate-spin" /></div>

        <section v-else-if="result.locked" class="max-w-2xl">
            <RouterLink :to="`/explore/spaces/${result.space.slug}`" class="inline-flex items-center gap-2 text-sm font-semibold text-fg-muted hover:text-fg"><ArrowLeft :size="17" /> {{ result.space.name }}</RouterLink>
            <div class="mt-6">
                <JoinPanel :icon="Lock" :title="`This post is in ${result.space.name}`" text="Conversations in this space are for its members. Sign in and join to read it." :back="back" />
            </div>
        </section>

        <section v-else class="max-w-3xl">
            <RouterLink :to="`/explore/spaces/${post.space.slug}`" class="inline-flex items-center gap-2 text-sm font-semibold text-fg-muted hover:text-fg"><ArrowLeft :size="17" /> {{ post.space.name }}</RouterLink>

            <article class="mt-6 rounded-[1.5rem] border border-line bg-surface p-6 sm:p-8">
                <div class="flex flex-wrap items-center gap-2 text-xs text-fg-subtle">
                    <PostTypeBadge :type="post.type" />
                    <span v-if="post.pinned" class="inline-flex items-center gap-1 font-semibold text-fg-muted"><Pin :size="12" /> Pinned</span>
                    <span v-if="post.locked" class="inline-flex items-center gap-1 font-semibold text-fg-muted"><Lock :size="12" /> Locked</span>
                </div>
                <h1 class="mt-3 text-2xl font-semibold leading-tight tracking-[-0.02em] text-fg sm:text-3xl">{{ post.title }}</h1>
                <p class="mt-2 text-sm text-fg-subtle">@{{ post.author }} · <time :datetime="post.created_at">{{ timeAgo(post.created_at) }}</time><template v-if="post.edited"> · edited</template></p>
                <!-- body_html is sanitized server-side to a small allow-list (App\Support\MailHtml) -->
                <div class="rich-text mt-6 leading-7 text-fg" v-html="post.body_html" />
                <p v-if="post.files_count" class="mt-4 inline-flex items-center gap-1.5 text-sm text-fg-subtle"><Paperclip :size="14" /> {{ filesNote(post.files_count) }}</p>
                <div v-if="post.tags.length" class="mt-5 flex flex-wrap gap-1.5">
                    <span v-for="tag in post.tags" :key="tag.slug" class="rounded-md bg-muted px-2 py-0.5 text-xs font-medium text-fg-muted">#{{ tag.name }}</span>
                </div>
                <div class="mt-5 flex flex-wrap items-center gap-4 border-t border-line pt-4 text-sm text-fg-subtle">
                    <span class="inline-flex items-center gap-1.5"><ThumbsUp :size="15" /> {{ post.score }} found this helpful</span>
                    <RouterLink :to="signInTo(back)" class="font-semibold text-primary-strong hover:underline">Sign in to vote or comment</RouterLink>
                </div>
                <ul v-if="post.comments.length" class="mt-4 space-y-2 border-t border-line pt-3">
                    <li v-for="comment in post.comments" :key="comment.id" class="text-sm leading-6 text-fg-muted">
                        <span class="whitespace-pre-line text-fg">{{ comment.body }}</span>
                        <span class="text-xs text-fg-subtle"> — @{{ comment.author }} · {{ timeAgo(comment.created_at) }}</span>
                    </li>
                </ul>
            </article>

            <h2 class="mt-8 text-lg font-semibold text-fg">{{ plural(post.answers.length, reply) }}</h2>
            <ul class="mt-4 space-y-4">
                <li v-for="answer in post.answers" :key="answer.id" class="rounded-2xl border bg-surface p-5 sm:p-6" :class="answer.accepted ? 'border-emerald-500/50 ring-1 ring-emerald-500/20' : 'border-line'">
                    <p v-if="answer.accepted" class="mb-3 inline-flex items-center gap-1.5 rounded-md bg-emerald-500/10 px-2 py-0.5 text-xs font-semibold text-emerald-700 dark:text-emerald-300"><CheckCircle2 :size="13" /> Accepted answer</p>
                    <div class="rich-text leading-7 text-fg" v-html="answer.body_html" />
                    <p v-if="answer.files_count" class="mt-3 inline-flex items-center gap-1.5 text-sm text-fg-subtle"><Paperclip :size="14" /> {{ filesNote(answer.files_count) }}</p>
                    <div class="mt-4 flex flex-wrap items-center gap-3 text-xs text-fg-subtle">
                        <span class="inline-flex items-center gap-1"><ThumbsUp :size="13" /> {{ answer.score }}</span>
                        <span class="ml-auto">@{{ answer.author }}<span v-if="answer.is_op" class="ml-1 rounded bg-muted px-1.5 py-0.5 font-semibold text-fg-muted">author</span> · {{ timeAgo(answer.created_at) }}<template v-if="answer.edited"> · edited</template></span>
                    </div>
                    <ul v-if="answer.comments.length" class="mt-3 space-y-2 border-t border-line pt-3">
                        <li v-for="comment in answer.comments" :key="comment.id" class="text-sm leading-6 text-fg-muted">
                            <span class="whitespace-pre-line text-fg">{{ comment.body }}</span>
                            <span class="text-xs text-fg-subtle"> — @{{ comment.author }} · {{ timeAgo(comment.created_at) }}</span>
                        </li>
                    </ul>
                </li>
            </ul>

            <div class="mt-6">
                <JoinPanel
                    :icon="MessageSquarePlus"
                    :title="post.locked ? 'This post is closed to new replies' : `Have something to add? Post your ${reply}.`"
                    :text="post.locked ? 'You can still join the space to follow the conversation.' : 'Create a free account or sign in. You’ll come straight back here.'"
                    :back="back"
                />
            </div>
        </section>
    </div>
</template>
