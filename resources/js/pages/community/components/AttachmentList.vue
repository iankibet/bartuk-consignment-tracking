<script setup>
import { ShConfirmAction } from '@iankibetsh/sh-tailwind';
import { FileText, X } from '@lucide/vue';
import { computed } from 'vue';

// Files on a post or answer. URLs are signed and expire, so they come fresh
// with every thread load. Images open full size in a new tab.
const props = defineProps({
    files: { type: Array, default: () => [] },
    canRemove: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);
const images = computed(() => props.files.filter((f) => f.image));
const documents = computed(() => props.files.filter((f) => !f.image));
const size = (bytes) => (bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);
const removeBtn = 'rounded-full bg-surface/90 p-1 text-fg-muted shadow-sm ring-1 ring-line hover:text-red-600';
</script>

<template>
    <div v-if="files.length" class="mt-5 space-y-3">
        <div v-if="images.length" class="grid grid-cols-2 gap-2 sm:grid-cols-3">
            <div v-for="file in images" :key="file.id" class="group relative overflow-hidden rounded-xl border border-line bg-muted">
                <a :href="file.url" target="_blank" rel="noopener" class="block">
                    <img :src="file.url" :alt="file.name" :width="file.width" :height="file.height" loading="lazy" class="aspect-[4/3] w-full object-cover transition group-hover:opacity-90">
                </a>
                <ShConfirmAction
                    v-if="canRemove"
                    url="community/attachments:destroy"
                    :data="{ id: file.id }"
                    title="Remove this image?"
                    message="This cannot be undone."
                    :btn-class="`absolute right-1.5 top-1.5 ${removeBtn}`"
                    @success="emit('changed')"
                >
                    <X :size="14" /><span class="sr-only">Remove {{ file.name }}</span>
                </ShConfirmAction>
            </div>
        </div>
        <ul v-if="documents.length" class="space-y-2">
            <li v-for="file in documents" :key="file.id" class="flex items-center gap-3 rounded-xl border border-line px-3 py-2">
                <FileText :size="18" class="shrink-0 text-red-600 dark:text-red-400" />
                <a :href="file.url" target="_blank" rel="noopener" class="min-w-0 flex-1 truncate text-sm font-medium text-fg hover:text-primary-strong hover:underline">{{ file.name }}</a>
                <span class="shrink-0 text-xs text-fg-subtle">{{ size(file.size) }}</span>
                <ShConfirmAction
                    v-if="canRemove"
                    url="community/attachments:destroy"
                    :data="{ id: file.id }"
                    title="Remove this file?"
                    message="This cannot be undone."
                    :btn-class="removeBtn"
                    @success="emit('changed')"
                >
                    <X :size="14" /><span class="sr-only">Remove {{ file.name }}</span>
                </ShConfirmAction>
            </li>
        </ul>
    </div>
</template>
