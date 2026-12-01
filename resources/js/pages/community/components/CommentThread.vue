<script setup>
import { timeAgo } from '@/lib/community';
import { ShConfirmAction, ShForm } from '@iankibetsh/sh-tailwind';
import { Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import HiddenNotice from './HiddenNotice.vue';
import ModerateButton from './ModerateButton.vue';
import ReportButton from './ReportButton.vue';

// Short comments under a post or answer, with an inline "add a comment" form.
const props = defineProps({
    targetType: { type: String, required: true },
    targetId: { type: Number, required: true },
    comments: { type: Array, default: () => [] },
    canComment: { type: Boolean, default: false },
    canModerate: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);
const open = ref(false);
const formKey = ref(0);
const fields = [
    { name: 'target_type', type: 'hidden', value: props.targetType },
    { name: 'target_id', type: 'hidden', value: props.targetId },
    { name: 'body', type: 'textarea', rows: 2, label: false, placeholder: 'Add a short comment' },
];
const iconBtn = 'rounded-md p-1 text-fg-subtle opacity-60 hover:bg-muted hover:text-fg group-hover:opacity-100 focus:opacity-100';
const added = () => { open.value = false; formKey.value++; emit('changed'); };
</script>

<template>
    <div v-if="comments.length || canComment" class="mt-4 border-t border-line pt-3">
        <ul v-if="comments.length" class="space-y-2">
            <li v-for="comment in comments" :key="comment.id" class="group flex items-start gap-2 text-sm">
                <div class="min-w-0 flex-1">
                    <HiddenNotice v-if="comment.hidden" :reason="comment.hidden_reason" compact class="mb-1 w-fit" />
                    <p class="leading-6 text-fg-muted" :class="comment.hidden ? 'opacity-70' : ''">
                        <span class="whitespace-pre-line text-fg">{{ comment.body }}</span>
                        <span class="text-xs text-fg-subtle"> — @{{ comment.author }} · {{ timeAgo(comment.created_at) }}<template v-if="comment.edited"> · edited</template></span>
                    </p>
                </div>
                <ReportButton v-if="!comment.mine" target-type="comment" :target-id="comment.id" kind="comment" icon-only :btn-class="iconBtn" />
                <ModerateButton v-if="canModerate" target-type="comment" :target-id="comment.id" :hidden="comment.hidden" kind="comment" icon-only :btn-class="iconBtn" @changed="emit('changed')" />
                <ShConfirmAction
                    v-if="comment.can_edit"
                    url="community/comments:destroy"
                    :data="{ id: comment.id }"
                    title="Delete this comment?"
                    message="This cannot be undone."
                    btn-class="rounded-md p-1 text-fg-subtle opacity-60 hover:bg-muted hover:text-red-600 group-hover:opacity-100 focus:opacity-100"
                    @success="emit('changed')"
                >
                    <Trash2 :size="14" /><span class="sr-only">Delete comment</span>
                </ShConfirmAction>
            </li>
        </ul>
        <template v-if="canComment">
            <button v-if="!open" type="button" class="mt-2 text-sm font-semibold text-fg-subtle hover:text-primary-strong" @click="open = true">Add a comment</button>
            <ShForm
                v-else
                :key="formKey"
                class="mt-2"
                action="community/comments:create"
                :fields="fields"
                :hidden-id="false"
                submit-label="Comment"
                success-message="Comment added"
                @success="added"
            />
        </template>
    </div>
</template>
