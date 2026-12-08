<script setup>
import { ShForm } from '@iankibetsh/sh-tailwind';
import { Pencil } from '@lucide/vue';
import { computed, ref, shallowRef } from 'vue';
import { withData } from '@/lib/formDefaults';

const props = defineProps({
    title: { type: String, required: true },
    items: { type: Array, default: () => [] },
    notes: String,
    record: { type: Object, required: true },
    fields: { type: Array, required: true },
    editable: Boolean,
    fieldDefaults: Function,
});
const emit = defineEmits(['updated']);

const formData = ref(null);
const originalData = shallowRef(null);
const formFields = shallowRef([]);
const saving = ref(false);
const editFields = computed(() => withData(formFields.value, formData.value));

const edit = () => {
    formFields.value = props.fields;
    originalData.value = { ...props.record };
    formData.value = originalData.value;
};
const finish = () => {
    saving.value = false;
    formData.value = null;
};
const onFieldChanged = (name, value, data) => {
    const defaults = props.fieldDefaults?.(name, value, data);
    if (defaults) formData.value = { ...formData.value, ...data, ...defaults };
};
const changesOnly = (data) => {
    const normalize = (value) => String(value ?? '');
    const changes = formFields.value.filter(({ name }) => normalize(data[name]) !== normalize(originalData.value[name]));
    if (!changes.length) {
        finish();
        return false;
    }
    return { id: originalData.value.id, ...Object.fromEntries(changes.map(({ name }) => [name, data[name]])) };
};
const saved = (response) => {
    finish();
    emit('updated', response);
};
</script>

<template>
    <section class="rounded-[1.5rem] border border-line bg-surface p-5 sm:p-6">
        <div class="flex items-center justify-between gap-3">
            <h2 class="font-semibold text-fg">{{ title }}</h2>
            <button v-if="editable && !formData" type="button" :aria-label="'Edit ' + title"
                class="inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-sm font-semibold text-primary-strong hover:bg-primary-soft" @click="edit">
                <Pencil :size="15" aria-hidden="true" /> Edit
            </button>
            <button v-else-if="formData" type="button" :disabled="saving"
                class="rounded-lg px-2 py-1 text-sm font-semibold text-fg-muted hover:bg-muted disabled:opacity-50" @click="finish">
                Cancel
            </button>
        </div>

        <ShForm v-if="formData" class="mt-4" action="ops/bls:update" :fields="editFields" :current-data="formData"
            :pre-submit="changesOnly" submit-label="Save changes" success-message="BL updated"
            @field-changed="onFieldChanged" @pre-submit="saving = true" @error="saving = false" @success="saved" />
        <dl v-else-if="items.length" class="mt-4 grid gap-x-6 gap-y-4 sm:grid-cols-2">
            <div v-for="item in items" :key="item.label" class="min-w-0">
                <dt class="text-xs font-semibold uppercase tracking-wide text-fg-subtle">{{ item.label }}</dt>
                <dd class="mt-1 wrap-break-word text-sm text-fg">
                    {{ item.value ?? '—' }}
                    <span v-if="item.note" class="ml-1 text-xs text-fg-subtle">({{ item.note }})</span>
                </dd>
            </div>
        </dl>
        <p v-else class="mt-3 whitespace-pre-line wrap-break-word text-sm text-fg">{{ notes || '—' }}</p>
    </section>
</template>
