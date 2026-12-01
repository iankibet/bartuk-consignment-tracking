import { getAuthStrategy, useUserStore } from '@iankibetsh/sh-core';
import { createRouter, createWebHistory } from 'vue-router';
import { handleHotUpdate, routes } from 'vue-router/auto-routes';
import { appName, homePathFor, isBackOfficeUser } from './lib/app';

// Routes come from the files in resources/js/pages (shPages() in vite.config.js):
//   pages/users/index.vue → /users, pages/users/[id].vue → /users/:id
//   pages/(admin)/…  → meta.admin, back-office roles only (admin, staff); others are sent home.
//                      Each screen is further gated by permissions (menu + Stream).
//   pages/(guest)/…  → meta.guest, signed-out pages (GuestLayout)
//   everything else  → meta.auth; App.vue picks AdminLayout or ClientLayout by role
// A page sets its own title / breadcrumbs / anything else with definePage({ meta }).
// Only routes that are not pages are listed here.
const extraRoutes = [
    // resolved in the guard once the user (and role) is known
    { path: '/', name: 'root', component: { render: () => null } },
    { path: '/notifications', redirect: '/settings/core/tab/notification-messages' },
    { path: '/:pathMatch(.*)*', redirect: '/' },
];

const router = createRouter({
    history: createWebHistory(),
    routes: [...routes, ...extraRoutes],
});

// dev: adding, renaming or removing a page updates the routes without a reload
if (import.meta.hot) {
    handleHotUpdate(router, () => extraRoutes.forEach((route) => router.addRoute(route)));
}

router.beforeEach(async (to) => {
    const authenticated = getAuthStrategy().isAuthenticated();
    const userStore = useUserStore();

    if (to.meta.guest) {
        return authenticated ? { name: 'root' } : true;
    }
    if (!authenticated) {
        if (to.name === 'root') return { name: 'login', replace: true };
        return to.meta.auth ? { name: 'login', query: { redirect: to.fullPath } } : true;
    }

    // signed in: make sure we know who (and which role) before routing on it
    if (!userStore.user) {
        try {
            await userStore.fetchUser('auth/user:current');
        } catch {
            getAuthStrategy().clear();
            return { name: 'login', query: { redirect: to.fullPath } };
        }
    }

    if (to.name === 'root') {
        return { path: homePathFor(userStore.user), replace: true };
    }
    if (to.meta.admin && !isBackOfficeUser(userStore.user)) {
        return { path: homePathFor(userStore.user) };
    }
    return true;
});

router.afterEach((to) => {
    document.title = to.meta.title ? `${to.meta.title} · ${appName}` : appName;
});

export default router;
