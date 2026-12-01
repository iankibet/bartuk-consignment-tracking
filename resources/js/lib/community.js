// Shared community vocabulary (member and admin pages): space access modes,
// post types and small formatting helpers.
import {
    Globe, HelpCircle, KeyRound, Lightbulb, Megaphone, MessagesSquare, Trophy, UserCheck,
} from '@lucide/vue';

export const accessModes = {
    open: { label: 'Open', hint: 'Anyone signed in can join', icon: Globe },
    request: { label: 'Approval needed', hint: 'A moderator approves each request', icon: UserCheck },
    entitlement: { label: 'Connected access', hint: 'Unlocked by an account connected from another system', icon: KeyRound },
};

export const accessOptions = Object.entries(accessModes).map(([value, mode]) => ({ value, label: `${mode.label} — ${mode.hint}` }));

export const membersLabel = (count) => `${count} ${count === 1 ? 'member' : 'members'}`;

// reply: what a response to this type is called. Status colours use alpha fills + dark variants.
export const postTypes = {
    question: { label: 'Question', reply: 'answer', icon: HelpCircle, tone: 'bg-sky-500/10 text-sky-700 dark:text-sky-300' },
    discussion: { label: 'Discussion', reply: 'reply', icon: MessagesSquare, tone: 'bg-primary-soft text-primary-strong' },
    tip: { label: 'Tip', reply: 'reply', icon: Lightbulb, tone: 'bg-amber-500/10 text-amber-700 dark:text-amber-300' },
    win: { label: 'Win', reply: 'reply', icon: Trophy, tone: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' },
    announcement: { label: 'Announcement', reply: 'reply', icon: Megaphone, tone: 'bg-violet-500/10 text-violet-700 dark:text-violet-300' },
};

export const postTypeOptions = (canAnnounce = false) => Object.entries(postTypes)
    .filter(([value]) => canAnnounce || value !== 'announcement')
    .map(([value, type]) => ({ value, label: type.label }));

export const plural = (count, word) => `${count} ${count === 1 ? word : `${word}s`}`;

const units = [['year', 31536000], ['month', 2592000], ['week', 604800], ['day', 86400], ['hour', 3600], ['minute', 60]];
export function timeAgo(value) {
    if (!value) return '';
    const seconds = Math.round((Date.now() - new Date(value).getTime()) / 1000);
    if (seconds < 60) return 'just now';
    const [unit, size] = units.find(([, s]) => seconds >= s) ?? ['minute', 60];
    return new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' }).format(-Math.floor(seconds / size), unit);
}

// Why a member reports something. Keys match App\Models\Community\Report::REASONS.
export const reportReasons = [
    { value: 'spam', label: 'Spam or advertising' },
    { value: 'unkind', label: 'Unkind, harassing or hateful' },
    { value: 'off_topic', label: 'Off topic for this space' },
    { value: 'unsafe', label: 'Unsafe or harmful' },
    { value: 'other', label: 'Something else' },
];

export const restrictionOptions = [1, 3, 7, 30].map((days) => ({ value: days, label: days === 1 ? '1 day' : `${days} days` }));
