<script setup>
import { shApis, shRepo } from '@iankibetsh/sh-core';
import { ThumbsUp } from '@lucide/vue';
import { ref } from 'vue';

// "Helpful" toggle for a post or answer. Updates in place from the server's count.
const props = defineProps({
    type: { type: String, required: true },   // post | answer
    item: { type: Object, required: true },   // { id, score, voted, mine }
});
const busy = ref(false);

async function toggle() {
    if (props.item.mine || busy.value) return;
    busy.value = true;
    try {
        const { data } = await shApis.doPost('community/votes:toggle', { params: [props.type, props.item.id] });
        props.item.voted = data.voted;
        props.item.score = data.score;
    } catch (reason) {
        shRepo.showToast(reason.response?.data?.message ?? 'Could not save your vote', 'error');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <button
        type="button"
        class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-sm font-semibold transition disabled:cursor-default"
        :class="item.voted ? 'bg-primary-soft text-primary-strong' : 'text-fg-muted hover:bg-muted hover:text-fg disabled:hover:bg-transparent'"
        :disabled="item.mine || busy"
        :aria-pressed="item.voted"
        :title="item.mine ? 'Your own post' : item.voted ? 'Remove helpful vote' : 'Mark as helpful'"
        @click.stop.prevent="toggle"
    >
        <ThumbsUp :size="15" :class="item.voted ? 'fill-current' : ''" />
        <span>{{ item.score }}</span>
        <span class="sr-only">helpful</span>
    </button>
</template>
