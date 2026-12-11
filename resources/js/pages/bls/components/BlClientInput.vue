<script setup>
import { useUserStore } from '@iankibetsh/sh-core';
import { SelectInput, ShDialogForm } from '@iankibetsh/sh-tailwind';
import { Plus } from '@lucide/vue';

defineOptions({ inheritAttrs: false });
defineProps({ modelValue: [Number, String] });
const emit = defineEmits(['update:modelValue', 'clearValidationErrors', 'clientCreated']);
const userStore = useUserStore();

const fields = [
    { name: 'name', label: 'Client name', required: true },
    { name: 'kra_pin', label: 'KRA PIN', placeholder: 'e.g. P051234567A' },
];

function clientCreated({ client }) {
    emit('update:modelValue', client.id);
    emit('clientCreated', client);
}
</script>

<template>
    <SelectInput
        v-bind="$attrs"
        :model-value="modelValue"
        @update:model-value="emit('update:modelValue', $event)"
        @clear-validation-errors="emit('clearValidationErrors')"
    />
    <ShDialogForm
        v-if="userStore.isAllowedTo('clients.create')"
        title="New client"
        action="admin/clients:create"
        :fields="fields"
        size="sm"
        submit-label="Add client"
        success-message="Client added"
        btn-class="mt-2 inline-flex items-center gap-2 text-sm font-semibold text-primary-strong hover:underline"
        @success="clientCreated"
    >
        <template #trigger><Plus :size="16" aria-hidden="true" /> Add client</template>
    </ShDialogForm>
</template>
