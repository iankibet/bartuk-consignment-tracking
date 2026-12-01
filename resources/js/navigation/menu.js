import {
    Building2,
    LayoutGrid,
    MessagesSquare,
    Settings,
    ScrollText,
    ShieldCheck,
    ShieldAlert,
    Users,
} from '@lucide/vue';

// Admin sidebar, grouped. Groups are always-visible section headings; items
// nest up to three levels with `children` (a parent has no `path`, it toggles).
// Items the user lacks the `permission` for are hidden; a parent or group with
// nothing visible left disappears. The branch holding the current page opens
// itself; in the collapsed rail a parent's children show in a flyout.
//
//   { label: 'Notifications', icon: Bell, children: [
//       { label: 'Inbox', path: '/notifications/all' },
//       { label: 'Settings', children: [
//           { label: 'Message templates', path: '/notifications', permission: 'notifications.list' },
//       ] },
//   ] }
export const menuGroups = [
    {
        label: 'Workspace',
        items: [
            { label: 'Users', path: '/users', icon: Users, permission: 'users.list' },
        ],
    },
    {
        label: 'Community',
        items: [
            { label: 'Spaces', path: '/spaces', icon: LayoutGrid, permission: 'community_admin.spaces.list' },
            { label: 'Moderation', path: '/moderation', icon: ShieldAlert, permission: 'community_admin.moderation.members' },
            { label: 'Browse as member', path: '/community', icon: MessagesSquare, permission: 'community.spaces' },
        ],
    },
    {
        label: 'Administration',
        items: [
            { label: 'Admins', path: '/admins', icon: ShieldCheck, permission: 'admins.list' },
            { label: 'Departments', path: '/departments', icon: Building2, permission: 'departments.list' },
        ],
    },
    {
        label: 'Activity',
        items: [
            { label: 'Access logs', path: '/access-logs', icon: ScrollText, permission: 'access_logs.list' },
        ],
    },
    {
        label: 'Configuration',
        items: [
            {
                label: 'Settings',
                icon: Settings,
                children: [
                    // Core shows if any of its tabs is allowed (only one tab so far)
                    { label: 'Core', path: '/settings/core', permission: 'settings.notification_messages.list' },
                ],
            },
        ],
    },
];

export default menuGroups;
