<script setup>
import { ShConfirmAction, ShSilentAction } from '@iankibetsh/sh-tailwind';
import { Archive, Check, Clock, Lock, LogOut, Plus, UserPlus } from '@lucide/vue';

// The one button that moves a member in or out of a space, driven by the
// server's join_state: member | pending | join | request | locked | archived.
const props = defineProps({
    space: { type: Object, required: true },
    size: { type: String, default: 'md' },
});
const emit = defineEmits(['changed']);

const base = 'inline-flex shrink-0 items-center whitespace-nowrap justify-center gap-2 rounded-xl font-semibold transition disabled:opacity-60';
const pad = props.size === 'sm' ? 'px-3 py-2 text-sm' : 'px-4 py-2.5 text-sm';
const primary = `${base} ${pad} bg-primary text-on-primary hover:bg-primary-hover`;
const quiet = `${base} ${pad} border border-line bg-surface text-fg-muted hover:border-line-strong hover:text-fg`;
const changed = (response) => emit('changed', response?.data ?? response);
</script>

<template>
    <ShSilentAction
        v-if="space.join_state === 'join'"
        url="community/spaces:join"
        :data="{ id: space.id }"
        :btn-class="primary"
        @success="changed"
    >
        <Plus :size="16" /> Join
    </ShSilentAction>

    <ShSilentAction
        v-else-if="space.join_state === 'request'"
        url="community/spaces:join"
        :data="{ id: space.id }"
        :btn-class="primary"
        @success="changed"
    >
        <UserPlus :size="16" /> Ask to join
    </ShSilentAction>

    <ShConfirmAction
        v-else-if="space.join_state === 'pending'"
        url="community/spaces:leave"
        :data="{ id: space.id }"
        title="Withdraw your request?"
        :message="`You can ask to join ${space.name} again later.`"
        :btn-class="quiet"
        @success="changed"
    >
        <Clock :size="16" /> Requested
    </ShConfirmAction>

    <ShConfirmAction
        v-else-if="space.join_state === 'member'"
        url="community/spaces:leave"
        :data="{ id: space.id }"
        :title="`Leave ${space.name}?`"
        message="You can join again at any time, unless the space needs approval."
        :btn-class="quiet"
        @success="changed"
    >
        <Check :size="16" class="text-primary-strong" /> Joined <span class="sr-only">— leave</span><LogOut :size="14" class="text-fg-subtle" aria-hidden="true" />
    </ShConfirmAction>

    <span v-else-if="space.join_state === 'archived'" :class="`${base} ${pad} bg-muted text-fg-subtle`">
        <Archive :size="16" /> Archived
    </span>

    <span v-else :class="`${base} ${pad} bg-muted text-fg-subtle`" title="Unlocked by an account connected from another system">
        <Lock :size="16" /> Locked
    </span>
</template>
