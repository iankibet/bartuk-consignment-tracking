import { accessOptions } from '@/lib/community';

// Shared create/edit schema for a community space.
export const spaceFields = [
    { name: 'name', label: 'Name', placeholder: 'e.g. GED Study Hall', required: true },
    { name: 'slug', label: 'Web address', placeholder: 'Leave blank to generate from the name', helper: 'Lowercase letters, numbers and dashes. Used in /community/spaces/<em>address</em>.' },
    { name: 'description', type: 'textarea', rows: 3, helper: 'What members talk about here. Up to 1,000 characters.' },
    { name: 'access', type: 'select', label: 'Who can join', options: accessOptions, required: true },
    {
        name: 'visibility', type: 'select', label: 'Who can read',
        options: [
            { value: 'members', label: 'Members only' },
            { value: 'public', label: 'Anyone, even signed out (read-only)' },
        ],
        helper: 'Public spaces can be read without an account; taking part still needs one. Not available for <strong>Connected access</strong>.',
    },
    {
        name: 'entitlement_keys',
        type: 'textarea',
        rows: 3,
        label: 'Access keys',
        placeholder: 'prepsaret:course:5500',
        helper: 'Only for <strong>Connected access</strong>. One per line, as <code>provider:key</code>. A member holding any of these keys can join.',
    },
    { name: 'status', type: 'select', label: 'Status', options: [{ value: 'active', label: 'Active' }, { value: 'archived', label: 'Archived — hidden, no new members' }] },
    { name: 'position', type: 'number', label: 'Sort order', min: 0, helper: 'Lower numbers show first.' },
];

// Table rows and props carry keys as an array; the textarea edits them as lines.
export const toFormData = (space) => ({
    ...space,
    entitlement_keys: Array.isArray(space.entitlement_keys) ? space.entitlement_keys.join('\n') : space.entitlement_keys ?? '',
});
