// The public (/explore) and member (/community) sides of the community mirror
// each other, so a shared link works whoever opens it: signed-out visitors are
// sent to the public page, signed-in members to the member page.
//   /community                → /explore
//   /community/spaces/:slug   → /explore/spaces/:slug
//   /community/posts/:id      → /explore/posts/:id
// Member-only pages (new post, saved, reports, profile) have no public twin.

import { appName } from './app';

// "Acme community", or just the app name when it already says community.
export const communityName = /community/i.test(appName) ? appName : `${appName} community`;

const PAIRS = [
    [/^\/community\/?$/, '/explore', /^\/explore\/?$/, '/community'],
    [/^\/community\/spaces\/?$/, '/explore', null, null],
    [/^\/community\/spaces\/([^/]+)\/?$/, '/explore/spaces/$1', /^\/explore\/spaces\/([^/]+)\/?$/, '/community/spaces/$1'],
    [/^\/community\/posts\/(\d+)\/?$/, '/explore/posts/$1', /^\/explore\/posts\/(\d+)\/?$/, '/community/posts/$1'],
];

/** Public twin of a member path, or null if it has none. */
export function publicPathFor(path) {
    for (const [member, target] of PAIRS) {
        if (member.test(path)) return path.replace(member, target);
    }
    return null;
}

/** Member twin of a public path (defaults to the member feed). */
export function memberPathFor(path) {
    for (const [, , pub, target] of PAIRS) {
        if (pub?.test(path)) return path.replace(pub, target);
    }
    return '/community';
}

/** Sign-in / sign-up links that bring the visitor back to the member page. */
export const signInTo = (memberPath) => ({ path: '/login', query: { redirect: memberPath } });
export const joinTo = (memberPath) => ({ path: '/register', query: { redirect: memberPath } });

/** Ask search engines not to index a public page unless the community allows it. */
export function setIndexable(indexable) {
    let tag = document.querySelector('meta[name="robots"]');
    if (!tag) {
        tag = document.createElement('meta');
        tag.name = 'robots';
        document.head.appendChild(tag);
    }
    tag.content = indexable ? 'index, follow' : 'noindex, nofollow';
}
