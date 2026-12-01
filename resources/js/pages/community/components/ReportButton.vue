<script setup>
import { reportReasons } from '@/lib/community';
import { ShDialogForm } from '@iankibetsh/sh-tailwind';
import { Flag } from '@lucide/vue';
import { computed } from 'vue';

// "Report" for someone else's post, answer or comment. Moderators of the space
// get a notification; enough reports hide the item until one reviews it.
const props = defineProps({
    targetType: { type: String, required: true },
    targetId: { type: Number, required: true },
    kind: { type: String, default: 'post' },
    btnClass: { type: String, default: '' },
    iconOnly: { type: Boolean, default: false },
});
const fields = computed(() => [
    { name: 'target_type', type: 'hidden', value: props.targetType },
    { name: 'target_id', type: 'hidden', value: props.targetId },
    { name: 'reason', label: 'What’s wrong?', options: reportReasons, required: true },
    { name: 'note', type: 'textarea', rows: 3, label: 'Anything moderators should know? (optional)', placeholder: 'Only moderators see this.' },
]);
</script>

<template>
    <ShDialogForm
        :title="`Report this ${kind}`"
        action="community/reports:create"
        :fields="fields"
        submit-label="Send report"
        success-message="Thanks. A moderator will take a look."
        :btn-class="btnClass"
    >
        <template #trigger><Flag :size="iconOnly ? 14 : 15" /><span :class="iconOnly ? 'sr-only' : ''">Report</span></template>
    </ShDialogForm>
</template>
