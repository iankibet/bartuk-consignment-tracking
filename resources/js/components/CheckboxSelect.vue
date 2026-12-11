<script setup>
import { computed, ref, watch } from 'vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    modelValue: { type: Array, default: () => [] },
    options: { type: Array, default: () => [] },
    label: { type: String, required: true },
    id: String,
    disabled: Boolean,
    isInvalid: Boolean,
    allowCustomEmail: Boolean,
});
const emit = defineEmits(['update:modelValue', 'clearValidationErrors']);

const emailInput = ref(null);
const email = ref('');
const emailError = ref('');
const enteredEmails = ref([]);
const selected = computed(() => props.modelValue ?? []);

watch(selected, (values) => {
    if (props.allowCustomEmail) {
        enteredEmails.value = [...new Set([...enteredEmails.value, ...values])];
    }
}, { immediate: true });

const items = computed(() => {
    const options = props.options.map((option) => typeof option === 'object'
        ? { value: option.value ?? option.id, label: option.label ?? option.name }
        : { value: option, label: option });
    return props.allowCustomEmail
        ? enteredEmails.value.map((value) => ({ value, label: value }))
        : options;
});

function toggle(value, checked) {
    const values = selected.value.filter((item) => item !== value);
    if (checked) values.push(value);
    emit('clearValidationErrors');
    emit('update:modelValue', values);
}

function addEmail() {
    const value = email.value.trim();
    if (!value) return;

    if (!emailInput.value.validity.valid) {
        emailError.value = 'Enter a valid email address.';
        emailInput.value.focus();
        return;
    }
    if (!enteredEmails.value.includes(value)) enteredEmails.value.push(value);
    toggle(value, true);
    email.value = '';
    emailError.value = '';
    emailInput.value.focus();
}
</script>

<template>
    <fieldset :id="allowCustomEmail ? undefined : id" :aria-label="label" :aria-invalid="isInvalid || undefined" :disabled="disabled" class="min-w-0 space-y-3">
        <div v-if="items.length" class="grid gap-2" :class="{ 'sm:grid-cols-2': !allowCustomEmail }">
            <label v-for="item in items" :key="item.value" class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-line p-2.5 text-sm text-fg hover:bg-muted">
                <input
                    type="checkbox"
                    class="mt-0.5 size-4 shrink-0 cursor-pointer accent-primary"
                    :checked="selected.includes(item.value)"
                    @change="toggle(item.value, $event.target.checked)"
                >
                <span class="min-w-0 wrap-break-word">{{ item.label }}</span>
            </label>
        </div>
        <p v-else-if="!allowCustomEmail" class="text-sm text-fg-muted">No options available.</p>

        <template v-if="allowCustomEmail">
            <div class="flex items-start gap-2">
                <input
                    :id="id"
                    ref="emailInput"
                    v-model="email"
                    type="email"
                    maxlength="255"
                    aria-label="Email address to add"
                    :aria-invalid="Boolean(emailError)"
                    placeholder="name@example.com"
                    class="min-w-0 flex-1 rounded-lg border border-line-strong bg-surface px-3 py-2 text-sm text-fg placeholder:text-fg-subtle focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                    @input="emailError = ''"
                    @keydown.enter.prevent.stop="addEmail"
                >
                <button type="button" class="rounded-lg border border-line px-3 py-2 text-sm font-semibold text-fg hover:bg-muted" @click="addEmail">Add email</button>
            </div>
            <p v-if="emailError" role="alert" class="text-sm text-red-700 dark:text-red-300">{{ emailError }}</p>
        </template>
    </fieldset>
</template>
