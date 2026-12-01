import { getAuthStrategy, useUserStore } from '@iankibetsh/sh-core';
import { createRouter, createWebHistory } from 'vue-router';
import { handleHotUpdate, routes } from 'vue-router/auto-routes';
import { appName, homePathFor, isAdminUser } from './lib/app';
import { memberPathFor, publicPathFor } from './lib/explore';

// Routes come from the files in resources/js/pages (shPages() in vite.config.js):
//   pages/users/index.vue → /users, pages/users/[id].vue → /users/:id
//   pages/(admin)/…  → meta.admin, admin roles only; others are sent to their home
//   pages/(guest)/…  → meta.guest, signed-out pages (GuestLayout)
//   pages/(public)/… → meta.public, the read-only community for visitors (PublicLayout);
//                      signed-in members are sent to the /community twin (lib/explore.js)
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
    if (to.meta.public) {
        return authenticated ? { path: memberPathFor(to.path), query: to.query, replace: true } : true;
    }
    if (!authenticated) {
        // Visitors land on the public community; shared member links open their public twin.
        if (to.name === 'root') return { path: '/explore', replace: true };
        const publicPath = publicPathFor(to.path);
        if (publicPath) return { path: publicPath, query: to.query, replace: true };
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
    if (to.meta.admin && !isAdminUser(userStore.user)) {
        return { path: homePathFor(userStore.user) };
    }
    return true;
});

router.afterEach((to) => {
    document.title = to.meta.title ? `${to.meta.title} · ${appName}` : appName;
});

export default router;
