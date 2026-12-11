<script setup>
import { useUserStore } from '@iankibetsh/sh-core';
import { SelectInput, ShDialogForm } from '@iankibetsh/sh-tailwind';
import { Plus } from '@lucide/vue';

defineOptions({ inheritAttrs: false });
defineProps({ modelValue: [Number, String] });
const emit = defineEmits(['update:modelValue', 'clearValidationErrors', 'destinationCreated']);
const userStore = useUserStore();

const fields = [
    { name: 'name', label: 'Site name', required: true, placeholder: 'e.g. Nakuru factory' },
    { name: 'address', label: 'Town or address' },
];

const payload = (data) => ({ ...data, roles: ['client_site'], is_active: true });
const saved = ({ location }) => {
    emit('update:modelValue', location.id);
    emit('destinationCreated', location);
};
</script>

<template>
    <SelectInput
        v-bind="$attrs"
        :model-value="modelValue"
        @update:model-value="emit('update:modelValue', $event)"
        @clear-validation-errors="emit('clearValidationErrors')"
    />
    <ShDialogForm
        v-if="userStore.isAllowedTo('transport_locations.manage')"
        title="New delivery destination"
        action="admin/transport-locations:save"
        :fields="fields"
        :pre-submit="payload"
        size="sm"
        submit-label="Save destination"
        success-message="Destination added"
        btn-class="mt-2 inline-flex items-center gap-2 text-sm font-semibold text-primary-strong hover:underline"
        @success="saved"
    >
        <template #trigger><Plus :size="16" aria-hidden="true" /> Add destination</template>
        <p class="text-sm text-fg-muted">You can reuse this destination on future BLs.</p>
    </ShDialogForm>
</template>
