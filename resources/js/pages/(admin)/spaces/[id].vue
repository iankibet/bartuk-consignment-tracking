<script setup>
import { useBreadcrumbLabel } from '@/lib/pageMeta';
import { accessModes, membersLabel } from '@/lib/community';
import { formatDate, useStreamline } from '@iankibetsh/sh-core';
import { ShDialogForm, ShTable } from '@iankibetsh/sh-tailwind';
import { ArrowLeft, ExternalLink, KeyRound, LoaderCircle, Pencil, Shield } from '@lucide/vue';
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import { spaceFields, toFormData } from './components/spaceForm';

definePage({ meta: { title: 'Manage space' } });

const route = useRoute();
const spaceId = Number(route.params.id);
const { props, getActionUrl, service } = useStreamline('admin/community-spaces', spaceId);
const space = computed(() => props.space);
useBreadcrumbLabel(() => space.value?.name);

const status = ref('');
const reload = ref(0);
const filters = [
    { value: '', label: 'Everyone' },
    { value: 'pending', label: 'Pending requests' },
    { value: 'active', label: 'Members' },
];
const columns = [
    { name: 'name', label: 'Person', sortable: false },
    { name: 'alias', label: 'Alias', sortable: false },
    { name: 'role', label: 'Role', sortable: false },
    { name: 'status', label: 'Status', sortable: false },
    { name: 'created_at', label: 'Since', sortable: false },
];
const actions = [
    { label: 'Approve', url: 'admin/community-spaces:approveMember', permission: 'community_admin.members.manage', show: (row) => row.status === 'pending' },
    { label: 'Make moderator', url: 'admin/community-spaces:toggleModerator', permission: 'community_admin.members.manage', show: (row) => row.status === 'active' && row.role !== 'moderator' },
    { label: 'Remove moderator', url: 'admin/community-spaces:toggleModerator', confirm: 'Remove moderator rights? They stay a member.', permission: 'community_admin.members.manage', show: (row) => row.role === 'moderator' },
    { label: 'Decline', url: 'admin/community-spaces:removeMember', confirm: 'Decline this request?', class: 'text-red-600', permission: 'community_admin.members.manage', show: (row) => row.status === 'pending' },
    { label: 'Remove', url: 'admin/community-spaces:removeMember', confirm: 'Remove this member from the space? They can ask to join again.', class: 'text-red-600', permission: 'community_admin.members.manage', show: (row) => row.status === 'active' },
];
</script>

<template>
    <div>
        <div v-if="!space" class="grid min-h-[20rem] place-items-center text-fg-muted"><LoaderCircle :size="28" class="animate-spin" /></div>
        <section v-else>
            <RouterLink to="/spaces" class="inline-flex items-center gap-2 text-sm font-semibold text-fg-muted hover:text-fg"><ArrowLeft :size="17" /> Back to spaces</RouterLink>

            <article class="mt-6 rounded-[1.5rem] border border-line bg-surface p-6 sm:p-8">
                <div class="flex flex-col gap-5 sm:flex-row sm:items-start sm:justify-between">
                    <div class="flex min-w-0 items-start gap-4">
                        <span class="grid size-14 shrink-0 place-items-center rounded-2xl bg-primary-soft text-xl font-bold text-primary-strong">{{ space.name.charAt(0).toUpperCase() }}</span>
                        <div class="min-w-0">
                            <h1 class="text-2xl font-semibold text-fg">{{ space.name }}</h1>
                            <p class="mt-1 flex flex-wrap items-center gap-x-2 text-sm text-fg-muted">
                                <span>{{ membersLabel(space.members_count) }}</span>
                                <span aria-hidden="true">·</span>
                                <span class="inline-flex items-center gap-1"><component :is="accessModes[space.access]?.icon" :size="14" />{{ accessModes[space.access]?.label }}</span>
                                <span aria-hidden="true">·</span>
                                <span class="capitalize">{{ space.status }}</span>
                            </p>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <RouterLink :to="`/community/spaces/${space.slug}`" class="inline-flex items-center gap-2 rounded-xl border border-line px-4 py-2.5 text-sm font-semibold text-fg-muted hover:border-line-strong hover:text-fg"><ExternalLink :size="16" /> View as member</RouterLink>
                        <ShDialogForm
                            v-if-user-can="'community_admin.spaces.update'"
                            title="Edit space"
                            :action="getActionUrl('update')"
                            :fields="spaceFields"
                            :current-data="toFormData(space)"
                            submit-label="Save changes"
                            success-message="Space updated"
                            btn-class="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary hover:bg-primary-hover"
                            @success="(res) => (props.space = res.space ?? res.data?.space)"
                        >
                            <template #trigger><Pencil :size="16" /> Edit</template>
                        </ShDialogForm>
                    </div>
                </div>
                <p v-if="space.description" class="mt-5 max-w-3xl whitespace-pre-line text-sm leading-6 text-fg-muted">{{ space.description }}</p>
                <p v-if="space.access === 'entitlement'" class="mt-4 flex flex-wrap items-center gap-2 text-sm text-fg-muted">
                    <KeyRound :size="15" class="text-fg-subtle" /> Unlocked by
                    <code v-for="key in space.entitlement_keys ?? []" :key="key" class="rounded-md bg-muted px-2 py-0.5 text-xs text-fg">{{ key }}</code>
                </p>
            </article>

            <article class="mt-6 rounded-[1.5rem] border border-line bg-surface p-4 sm:p-6">
                <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <h2 class="font-semibold text-fg">People</h2>
                    <div class="inline-flex rounded-xl bg-muted p-1 text-sm font-semibold" role="tablist" aria-label="Filter people">
                        <button v-for="option in filters" :key="option.value" type="button" role="tab" :aria-selected="status === option.value" class="rounded-lg px-3 py-1.5 transition" :class="status === option.value ? 'bg-surface text-fg shadow-sm' : 'text-fg-muted hover:text-fg'" @click="status = option.value">{{ option.label }}</button>
                    </div>
                </div>
                <ShTable
                    :endpoint="getActionUrl('members', spaceId)"
                    :columns="columns"
                    :actions="actions"
                    :params="{ status }"
                    :reload="reload"
                    search-placeholder="Search by name, email or alias"
                    empty-message="Nobody here yet."
                    :cache="false"
                    @loaded="() => service.reload()"
                >
                    <template #cell-name="{ row }">
                        <span class="block font-medium text-fg">{{ row.name }}</span>
                        <span class="block text-xs text-fg-subtle">{{ row.email }}</span>
                    </template>
                    <template #cell-alias="{ value }"><span class="text-sm text-fg-muted">@{{ value }}</span></template>
                    <template #cell-role="{ value }">
                        <span v-if="value === 'moderator'" class="inline-flex items-center gap-1 rounded-md bg-primary-soft px-2 py-0.5 text-xs font-semibold text-primary-strong"><Shield :size="12" /> Moderator</span>
                        <span v-else class="text-xs text-fg-subtle">Member</span>
                    </template>
                    <template #cell-status="{ value }">
                        <span class="rounded-md px-2 py-0.5 text-xs font-semibold" :class="value === 'pending' ? 'bg-amber-500/10 text-amber-700 dark:text-amber-300' : 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'">{{ value === 'pending' ? 'Pending' : 'Active' }}</span>
                    </template>
                    <template #cell-created_at="{ value }"><span class="text-xs text-fg-subtle">{{ formatDate(value) }}</span></template>
                </ShTable>
            </article>
        </section>
    </div>
</template>
