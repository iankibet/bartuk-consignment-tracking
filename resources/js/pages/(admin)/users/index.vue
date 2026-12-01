<script setup>
import { ShTable } from '@iankibetsh/sh-tailwind';
import { appName } from '@/lib/app';

const columns = [
    { name: 'name', label: 'Name' },
    { name: 'email', label: 'Email address' },
    { name: 'phone', label: 'Phone' },
    { name: 'role', label: 'Role' },
    { name: 'created_at', label: 'Joined', format: 'date' },
];

</script>

<template>
    <div>
        <section>
            <div class="mb-8 flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="max-w-2xl leading-7 text-fg-muted">
                        Search, sort, and review everyone who has joined {{ appName }}.
                    </p>
                </div>
                <div class="rounded-2xl border border-primary/20 bg-primary-soft px-4 py-3 text-sm text-primary-strong">
                    Live directory
                </div>
            </div>

            <div class="rounded-[1.5rem] border border-line bg-surface p-4 shadow-[0_24px_70px_-45px_rgba(15,35,30,0.45)] sm:p-6">
                <ShTable
                    endpoint="admin/users:list"
                    :columns="columns"
                    search-placeholder="Search by name, email, phone, or role"
                    sort-by="created_at"
                    sort-method="desc"
                    empty-message="No registered users yet."
                    cache
                />
            </div>
        </section>
    </div>
</template>
