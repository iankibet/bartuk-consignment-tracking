import { markRaw } from 'vue';
import RichTextEditor from '@/components/RichTextEditor.vue';
import { postTypeOptions } from '@/lib/community';

const editor = markRaw(RichTextEditor);

// Fields for creating or editing a post. `spaces` only on create.
export function postFields({ spaces = null, canAnnounce = false, tagOptions = [] } = {}) {
    return [
        ...(spaces ? [{ name: 'space_id', type: 'select', label: 'Space', placeholder: 'Choose a space', options: spaces.map((s) => ({ value: s.id, label: s.name })), required: true }] : []),
        { name: 'type', type: 'select', label: 'Kind of post', options: postTypeOptions(canAnnounce), required: true },
        { name: 'title', label: 'Title', placeholder: 'Ask or say it in one line', required: true },
        { name: 'body', label: 'Details', component: editor, props: { label: 'Post details' }, required: true },
        {
            name: 'tags', type: 'suggest', multiple: true, allowCustom: true, label: 'Tags',
            options: tagOptions, helper: 'Up to 5 topics, e.g. <em>algebra</em> or <em>test-day</em>.',
        },
        filesField(),
    ];
}

// Images or PDFs, sent with the form (ShForm switches to multipart). Limits match
// App\Services\Community\Attachments. On edit, these are added to the existing files.
export const filesField = (label = 'Images or PDFs') => ({
    name: 'files', type: 'file', multiple: true, label,
    accept: 'image/jpeg,image/png,image/gif,image/webp,application/pdf',
    helper: 'Optional. Up to 5 files, 10 MB each. Photo location data is removed.',
});

export const replyField = (label, { files = true } = {}) => [
    { name: 'body', label: false, component: editor, props: { label } },
    ...(files ? [filesField('Attach images or PDFs')] : []),
];
