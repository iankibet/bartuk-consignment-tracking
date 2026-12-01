<script setup>
import { ShDialogForm, ShSilentAction } from '@iankibetsh/sh-tailwind';
import { Eye, EyeOff } from '@lucide/vue';
import { computed } from 'vue';

// Moderator-only: hide an item from members (reversible), or restore it.
const props = defineProps({
    targetType: { type: String, required: true },
    targetId: { type: Number, required: true },
    hidden: { type: Boolean, default: false },
    kind: { type: String, default: 'post' },
    btnClass: { type: String, default: '' },
    iconOnly: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);
const fields = computed(() => [
    { name: 'target_type', type: 'hidden', value: props.targetType },
    { name: 'target_id', type: 'hidden', value: props.targetId },
    { name: 'reason', type: 'textarea', rows: 2, label: 'Reason (the author sees this)', placeholder: 'e.g. Please keep it kind' },
]);
const size = computed(() => (props.iconOnly ? 14 : 15));
</script>

<template>
    <ShSilentAction
        v-if="hidden"
        url="community/moderation:restore"
        :data="{ target_type: targetType, target_id: targetId }"
        :btn-class="btnClass"
        @success="emit('changed')"
    >
        <Eye :size="size" /><span :class="iconOnly ? 'sr-only' : ''">Restore</span>
    </ShSilentAction>
    <ShDialogForm
        v-else
        :title="`Hide this ${kind}?`"
        action="community/moderation:hide"
        :fields="fields"
        submit-label="Hide from members"
        success-message="Hidden from members"
        :btn-class="btnClass"
        @success="emit('changed')"
    >
        <template #trigger><EyeOff :size="size" /><span :class="iconOnly ? 'sr-only' : ''">Hide</span></template>
    </ShDialogForm>
</template>
