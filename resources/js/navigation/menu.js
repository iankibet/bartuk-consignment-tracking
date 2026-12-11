import {
    Anchor,
    Building2,
    Contact,
    FileText,
    LayoutDashboard,
    Layers,
    Container,
    Ship,
    Truck,
    Settings,
    ScrollText,
    ShieldCheck,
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
        label: 'Operations',
        items: [
            { label: 'Dashboard', path: '/dashboard', icon: LayoutDashboard, permission: 'dashboard.view' },
            { label: 'Bills of lading', path: '/bls', icon: FileText, permission: 'bls.list' },
            { label: 'Containers', path: '/containers', icon: Container, permission: 'containers.list' },
            { label: 'Loading queue', path: '/loading-queue', icon: Truck, permission: 'loading_queue.list' },
            { label: 'Transport', icon: Truck, children: [
                { label: 'Dispatch and storage', path: '/transport', permission: 'container_transport.list' },
                { label: 'Trucks', path: '/transport/trucks', permission: 'trucks.list' },
                { label: 'Locations', path: '/transport/locations', permission: 'transport_locations.list' },
            ] },
            { label: 'Voyages', path: '/voyages', icon: Ship, permission: 'voyages.list' },
            { label: 'Shipping lines', path: '/shipping-lines', icon: Anchor, permission: 'shipping_lines.list' },
            { label: 'BL categories', path: '/bl-categories', icon: Layers, permission: 'bl_categories.list' },
        ],
    },
    {
        label: 'Workspace',
        items: [
            { label: 'Clients', path: '/clients', icon: Contact, permission: 'clients.list' },
            { label: 'Users', path: '/users', icon: Users, permission: 'users.list' },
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
                    { label: 'Core', path: '/settings/core', permission: 'settings.notification_messages.list' },
                    { label: 'Charge clock', path: '/settings/core/tab/charge-clock', permission: 'settings.charge_clock.view' },
                    { label: 'Public holidays', path: '/settings/core/tab/public-holidays', permission: 'settings.public_holidays.list' },
                    { label: 'Daily report', path: '/settings/core/tab/daily-report', permission: 'settings.daily_report.view' },
                ],
            },
        ],
    },
];

export default menuGroups;
