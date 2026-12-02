// App identity + role helpers shared by the layouts and router.

// From <meta name="application-name"> (config('app.name')), so renaming the
// app needs no frontend rebuild.
export const appName = document.querySelector('meta[name="application-name"]')?.content || 'Workspace';

export const initialsOf = (name, fallback = 'U') => name
    ?.split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0])
    .join('')
    .toUpperCase() || fallback;

export const appInitials = initialsOf(appName, 'A');

// Roles (see App\Models\User and AGENTS.md):
//   admin / super_admin: permissions come from their department
//   staff:  clearing-agent staff; permissions from the module files' `roles`
//   client: an importer's read-only login, tied to one client (users.client_id)
// Admins and staff get the back office (sidebar layout + pages/(admin)/… routes);
// clients get the client layout.
export const ADMIN_ROLES = ['admin', 'super_admin'];
export const BACK_OFFICE_ROLES = [...ADMIN_ROLES, 'staff'];
export const isAdminUser = (user) => ADMIN_ROLES.includes(user?.role);
export const isBackOfficeUser = (user) => BACK_OFFICE_ROLES.includes(user?.role);
export const isClientUser = (user) => user?.role === 'client';

// Back office lands on the dashboard; clients on their consignments.
export const homePathFor = (user) => (isBackOfficeUser(user) ? '/dashboard' : '/bls');
