<script setup>
import { useThreadLive } from '@/composables/useThreadLive';
import { useBreadcrumbLabel } from '@/lib/pageMeta';
import { plural, postTypes, timeAgo } from '@/lib/community';
import { shApis, shRepo } from '@iankibetsh/sh-core';
import { ShConfirmAction, ShDialogForm, ShForm, ShSilentAction } from '@iankibetsh/sh-tailwind';
import { ArrowLeft, Bell, BellOff, Bookmark, BookmarkCheck, CheckCircle2, LoaderCircle, Lock, Pencil, Pin, Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AttachmentList from '../components/AttachmentList.vue';
import CommentThread from '../components/CommentThread.vue';
import HiddenNotice from '../components/HiddenNotice.vue';
import ModerateButton from '../components/ModerateButton.vue';
import PostTypeBadge from '@/components/community/PostTypeBadge.vue';
import ReportButton from '../components/ReportButton.vue';
import VoteButton from '../components/VoteButton.vue';
import { postFields, replyField } from '../components/postForm';

definePage({ meta: { title: 'Post' } });

const route = useRoute();
const router = useRouter();
const post = ref(null);
const tags = ref([]);
const replyKey = ref(0);

async function load() {
    try {
        const { data } = await shApis.doPost('community/posts:get', { params: [Number(route.params.id)] });
        post.value = data.post;
    } catch (reason) {
        shRepo.showToast(reason.response?.data?.message ?? 'Post not found', 'error');
        router.replace('/community');
    }
}
watch(() => route.params.id, (id) => { if (id) { post.value = null; load(); } }, { immediate: true });

// Live replies (D02): someone else changed this thread, so refetch it quietly and
// briefly highlight answers that weren't on screen before.
const fresh = ref(new Set());
let freshTimer = null;
const { live } = useThreadLive(() => post.value?.id, async (event) => {
    if (event.change === 'post.deleted') {
        shRepo.showToast('This post was deleted', 'info');
        router.replace(`/community/spaces/${post.value.space.slug}`);
        return;
    }
    const before = new Set(post.value.answers.map((a) => a.id));
    await load();
    const added = (post.value?.answers ?? []).filter((a) => !before.has(a.id)).map((a) => a.id);
    if (added.length) {
        fresh.value = new Set(added);
        clearTimeout(freshTimer);
        freshTimer = setTimeout(() => { fresh.value = new Set(); }, 4000);
    }
});
shApis.doPost('community/tags:options').then(({ data }) => { tags.value = data; }).catch(() => {});
useBreadcrumbLabel(() => post.value?.title);

const reply = computed(() => postTypes[post.value?.type]?.reply ?? 'reply');
const editFields = computed(() => postFields({ canAnnounce: post.value?.can_moderate, tagOptions: tags.value }));
const editData = computed(() => post.value && ({
    id: post.value.id, type: post.value.type, title: post.value.title, body: post.value.body_html, tags: post.value.tags.map((t) => t.name),
}));
const answerEndpoint = computed(() => `streamline?action=create&stream=community/answers&params[0]=${post.value?.id}`);
const replied = () => { replyKey.value++; load(); };
const quietBtn = 'inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-sm font-semibold text-fg-muted transition hover:bg-muted hover:text-fg';
</script>

<template>
    <div>
        <div v-if="!post" class="grid min-h-[20rem] place-items-center text-fg-muted"><LoaderCircle :size="28" class="animate-spin" /></div>

        <section v-else class="max-w-3xl">
            <RouterLink :to="`/community/spaces/${post.space.slug}`" class="inline-flex items-center gap-2 text-sm font-semibold text-fg-muted hover:text-fg"><ArrowLeft :size="17" /> {{ post.space.name }}</RouterLink>

            <article class="mt-6 rounded-[1.5rem] border border-line bg-surface p-6 sm:p-8">
                <div class="flex flex-wrap items-center gap-2 text-xs text-fg-subtle">
                    <PostTypeBadge :type="post.type" />
                    <span v-if="post.pinned" class="inline-flex items-center gap-1 font-semibold text-fg-muted"><Pin :size="12" /> Pinned</span>
                    <span v-if="post.locked" class="inline-flex items-center gap-1 font-semibold text-fg-muted"><Lock :size="12" /> Locked</span>
                </div>
                <h1 class="mt-3 text-2xl font-semibold leading-tight tracking-[-0.02em] text-fg sm:text-3xl">{{ post.title }}</h1>
                <p class="mt-2 text-sm text-fg-subtle">
                    @{{ post.author }} · <time :datetime="post.created_at" :title="new Date(post.created_at).toLocaleString()">{{ timeAgo(post.created_at) }}</time><template v-if="post.edited"> · edited</template>
                </p>

                <HiddenNotice v-if="post.hidden" :reason="post.hidden_reason" class="mt-5" />

                <!-- body_html is sanitized server-side to a small allow-list (App\Support\MailHtml) -->
                <div class="rich-text mt-6 leading-7 text-fg" v-html="post.body_html" />

                <AttachmentList :files="post.attachments" :can-remove="post.can_edit" @changed="load" />

                <div v-if="post.tags.length" class="mt-5 flex flex-wrap gap-1.5">
                    <span v-for="tag in post.tags" :key="tag.slug" class="rounded-md bg-muted px-2 py-0.5 text-xs font-medium text-fg-muted">#{{ tag.name }}</span>
                </div>

                <div class="mt-5 flex flex-wrap items-center gap-1 border-t border-line pt-4">
                    <VoteButton type="post" :item="post" />
                    <ShSilentAction url="community/posts:toggleBookmark" :data="{ id: post.id }" :btn-class="post.bookmarked ? `${quietBtn} text-primary-strong` : quietBtn" @success="(res) => (post.bookmarked = res.bookmarked ?? res.data?.bookmarked)">
                        <component :is="post.bookmarked ? BookmarkCheck : Bookmark" :size="15" /> {{ post.bookmarked ? 'Saved' : 'Save' }}
                    </ShSilentAction>
                    <ShSilentAction url="community/posts:toggleFollow" :data="{ id: post.id }" :btn-class="quietBtn" :title="post.following ? 'You get notified about new replies' : 'Get notified about new replies'" @success="(res) => (post.following = res.following ?? res.data?.following)">
                        <component :is="post.following ? BellOff : Bell" :size="15" /> {{ post.following ? 'Unfollow' : 'Follow' }}
                    </ShSilentAction>
                    <ShDialogForm
                        v-if="post.can_edit"
                        title="Edit post"
                        action="community/posts:update"
                        :fields="editFields"
                        :current-data="editData"
                        size="lg"
                        submit-label="Save changes"
                        success-message="Post updated"
                        :btn-class="quietBtn"
                        @success="load"
                    >
                        <template #trigger><Pencil :size="15" /> Edit</template>
                    </ShDialogForm>
                    <ReportButton v-if="!post.mine" target-type="post" :target-id="post.id" :btn-class="quietBtn" />
                    <template v-if="post.can_moderate">
                        <ModerateButton target-type="post" :target-id="post.id" :hidden="post.hidden" :btn-class="quietBtn" @changed="load" />
                        <ShSilentAction url="community/posts:togglePin" :data="{ id: post.id }" :btn-class="quietBtn" @success="load"><Pin :size="15" /> {{ post.pinned ? 'Unpin' : 'Pin' }}</ShSilentAction>
                        <ShSilentAction url="community/posts:toggleLock" :data="{ id: post.id }" :btn-class="quietBtn" @success="load"><Lock :size="15" /> {{ post.locked ? 'Unlock' : 'Lock' }}</ShSilentAction>
                    </template>
                    <ShConfirmAction
                        v-if="post.can_edit"
                        url="community/posts:destroy"
                        :data="{ id: post.id }"
                        title="Delete this post?"
                        :message="`Its ${reply}s and comments go with it.`"
                        success-message="Post deleted"
                        :btn-class="`${quietBtn} hover:text-red-600`"
                        @success="router.push(`/community/spaces/${post.space.slug}`)"
                    >
                        <Trash2 :size="15" /> Delete
                    </ShConfirmAction>
                </div>

                <CommentThread target-type="post" :target-id="post.id" :comments="post.comments" :can-comment="post.can_contribute" :can-moderate="post.can_moderate" @changed="load" />
            </article>

            <div class="mt-8 flex items-center justify-between gap-3">
                <h2 class="text-lg font-semibold text-fg">{{ plural(post.answers.length, reply) }}</h2>
                <span v-if="live" class="inline-flex items-center gap-1.5 text-xs font-semibold text-fg-subtle" title="New replies appear here as they're posted">
                    <span class="relative flex size-2"><span class="absolute inline-flex size-full animate-ping rounded-full bg-emerald-500/60 motion-reduce:hidden" /><span class="relative inline-flex size-2 rounded-full bg-emerald-500" /></span>
                    Live
                </span>
            </div>

            <ul class="mt-4 space-y-4">
                <li
                    v-for="answer in post.answers"
                    :key="answer.id"
                    class="rounded-2xl border bg-surface p-5 transition-shadow duration-700 sm:p-6"
                    :class="[answer.accepted ? 'border-emerald-500/50 ring-1 ring-emerald-500/20' : 'border-line', fresh.has(answer.id) ? 'ring-2 ring-primary/40' : '']"
                >
                    <HiddenNotice v-if="answer.hidden" :reason="answer.hidden_reason" />
                    <p v-if="answer.accepted" class="mb-3 inline-flex items-center gap-1.5 rounded-md bg-emerald-500/10 px-2 py-0.5 text-xs font-semibold text-emerald-700 dark:text-emerald-300"><CheckCircle2 :size="13" /> Accepted answer</p>
                    <div class="rich-text leading-7 text-fg" v-html="answer.body_html" />
                    <AttachmentList :files="answer.attachments" :can-remove="answer.can_edit" @changed="load" />
                    <div class="mt-4 flex flex-wrap items-center gap-1">
                        <VoteButton type="answer" :item="answer" />
                        <ShSilentAction
                            v-if="post.can_accept"
                            url="community/answers:accept"
                            :data="{ id: answer.id }"
                            :btn-class="answer.accepted ? 'inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-sm font-semibold text-emerald-700 hover:bg-emerald-500/10 dark:text-emerald-300' : quietBtn"
                            @success="load"
                        >
                            <CheckCircle2 :size="15" /> {{ answer.accepted ? 'Accepted' : 'Accept' }}
                        </ShSilentAction>
                        <ShDialogForm
                            v-if="answer.can_edit"
                            :title="`Edit ${reply}`"
                            action="community/answers:update"
                            :fields="replyField(`Edit ${reply}`)"
                            :current-data="{ id: answer.id, body: answer.body_html }"
                            size="lg"
                            submit-label="Save"
                            success-message="Saved"
                            :btn-class="quietBtn"
                            @success="load"
                        >
                            <template #trigger><Pencil :size="15" /> Edit</template>
                        </ShDialogForm>
                        <ReportButton v-if="!answer.mine" target-type="answer" :target-id="answer.id" :kind="reply" :btn-class="quietBtn" />
                        <ModerateButton v-if="post.can_moderate" target-type="answer" :target-id="answer.id" :hidden="answer.hidden" :kind="reply" :btn-class="quietBtn" @changed="load" />
                        <ShConfirmAction
                            v-if="answer.can_edit"
                            url="community/answers:destroy"
                            :data="{ id: answer.id }"
                            :title="`Delete this ${reply}?`"
                            message="Its comments go with it."
                            :btn-class="`${quietBtn} hover:text-red-600`"
                            @success="load"
                        >
                            <Trash2 :size="15" /> Delete
                        </ShConfirmAction>
                        <span class="ml-auto text-xs text-fg-subtle">
                            @{{ answer.author }}<span v-if="answer.is_op" class="ml-1 rounded bg-muted px-1.5 py-0.5 font-semibold text-fg-muted">author</span>
                            · {{ timeAgo(answer.created_at) }}<template v-if="answer.edited"> · edited</template>
                        </span>
                    </div>
                    <CommentThread target-type="answer" :target-id="answer.id" :comments="answer.comments" :can-comment="post.can_contribute" :can-moderate="post.can_moderate" @changed="load" />
                </li>
            </ul>

            <div class="mt-6 rounded-2xl border border-line bg-surface p-5 sm:p-6">
                <template v-if="post.can_contribute">
                    <h2 class="font-semibold text-fg">Your {{ reply }}</h2>
                    <ShForm
                        :key="replyKey"
                        class="mt-3"
                        :action="answerEndpoint"
                        :fields="replyField(`Your ${reply}`)"
                        :hidden-id="false"
                        :submit-label="`Post ${reply}`"
                        :success-message="`${reply.charAt(0).toUpperCase()}${reply.slice(1)} posted`"
                        @success="replied"
                    />
                </template>
                <p v-else-if="post.locked" class="flex items-center gap-2 text-sm text-fg-muted"><Lock :size="16" /> This post is locked. New {{ reply }}s are turned off.</p>
                <p v-else class="text-sm text-fg-muted">Join <RouterLink :to="`/community/spaces/${post.space.slug}`" class="font-semibold text-primary-strong hover:underline">{{ post.space.name }}</RouterLink> to {{ reply }}.</p>
            </div>
        </section>
    </div>
</template>
