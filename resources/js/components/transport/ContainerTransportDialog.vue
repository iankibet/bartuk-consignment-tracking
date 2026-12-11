<script setup>
import { ShDialog } from '@iankibetsh/sh-tailwind';
import { computed } from 'vue';
import ContainerTransportPanel from './ContainerTransportPanel.vue';

const target = defineModel({ type: Object, default: null });
const emit = defineEmits(['changed']);
const containerId = computed(() => target.value?.container_id ?? target.value?.id);
const open = computed({ get: () => Boolean(target.value), set: (value) => { if (!value) target.value = null; } });
</script>

<template>
    <ShDialog v-model:open="open" :title="`Transport · ${target?.container_number ?? ''}`">
        <ContainerTransportPanel v-if="containerId" :container-id="containerId" @changed="emit('changed')" @navigate="open = false" />
    </ShDialog>
</template>
