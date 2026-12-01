# GitHub Copilot instructions

Full guide: [`AGENTS.md`](../AGENTS.md). This is the short form.

**Stack:** Laravel 13 + Vue 3 SPA on the sh stack — `iankibet/laravel-streamline`
(transport), `iankibet/shbackend` (permissions/tables/logs), `@iankibetsh/sh-core`
(`useStreamline`, `shApis`, auth), `@iankibetsh/sh-tailwind` (`ShForm`, `ShTable`,
`ShDialog`, `ShDialogForm`, `ShConfirmAction`, `ShSilentAction`).

## Backend

- A server action the SPA calls = a public method on an `App\Streams\**\*Stream` class,
  addressed as `folder/class:method`. Always use Streamline for these — not
  `routes/api.php` or resource controllers.
- Routes + controllers are still correct for non-Streamline traffic: inbound webhooks
  / third-party callbacks, file downloads/uploads and streamed responses, and browser
  redirect ceremonies (OAuth/WebAuthn — see `PasskeyController`). Keep them in
  `routes/web.php` and note why they can't be a Stream.
- `#[Permission('module.action')]` on every method (and the class where it applies).
- Validate with `#[Validate([...])]` or `Validator::validate(request()->all(), [...])`;
  return **field-keyed** errors on `422`.
- Listings: `return $query->tableResponse([...searchable columns]);`
- Mutations: `return ['status' => 'success', ...];`
- Audit with `ShRepository::storeLog($slug, $message, $model)`.
- User-facing messages: `Notifier::send($slug, $notifiable, [...])` + `config/notifications.php`.
- `params` are positional method args; object args also merge into the request body.

## Frontend

- Data: `useStreamline('folder/class')` → `{ service, props, loading, getActionUrl }`;
  or `shApis.doPost('folder/class:method', body)`. Endpoints are always `folder/class:method`.
- **Listings → `ShTable`** with `:columns` / `:actions` — never a hand-built table +
  pagination. Action keys resolve `handler` → `emit` → `link` → `popup` → `url` (+ `confirm`).
- **Create/edit → `ShForm` or `ShDialogForm`** with a `:fields` schema — never
  `<form>` + manual axios. `:current-data` prefills edits. Let it render `422` errors;
  don't catch/toast them.
- **Modals/drawers → `ShDialog` / `ShDrawer` / `ShDialogBtn`** — never a custom
  `fixed inset-0` overlay. Overlays that must survive refresh / be linkable / stack
  → URL popups (`<ShPopups />`, `ShPopupLink`, `usePopups().open()`, ShTable `popup:`).
- **One-shot request buttons → `ShConfirmAction`** (confirm → POST → toast) or
  **`ShSilentAction`** (no confirm) — never `window.confirm` + axios.
- Gate UI with `v-if-user-can` / `useUserStore().isAllowedTo(slug)`; give menu items a `permission`.
- `pages/(admin)/departments/index.vue` still hand-rolls its create modal + form — legacy, do not copy.

## Layouts & colours

- Pages are the routes (`shPages()` in `vite.config.js`), no route list:
  `pages/(admin)/departments/index.vue` → `/departments`, `[id].vue` → `/departments/:id`.
  `(admin)/` → `meta.admin`, `(guest)/` → signed-out, otherwise any signed-in user.
  Title and breadcrumbs are derived from the URL; override with `definePage({ meta })`.
  Feature-only components go in the feature's `components/` folder (never a route),
  helpers beside the pages; shared ones in `components/` / `lib/`, imported as `@/…`.
- Pages never import a layout: `App.vue` picks Guest / Admin / Client from the route
  and the user's role. Admin-only pages live under `pages/(admin)/`; menu items live in
  grouped `navigation/menu.js`. Last breadcrumb: `useBreadcrumbLabel()`.
- Colours only via design tokens (`bg-surface`, `text-fg`, `border-line`,
  `bg-primary text-on-primary`, `bg-primary-soft text-primary-strong`, …) so brand
  colours (`THEME_PRIMARY` / `THEME_SECONDARY`) and dark mode work. Never `bg-white`,
  `text-slate-*`, hex values or a hard-coded app name.

## Package API docs

The installed packages ship their own docs, version-matched. Read them for exact
props/options: `node_modules/@iankibetsh/sh-tailwind/llms.txt` (index of
`documentation/*.md`) and `node_modules/@iankibetsh/sh-core/README.md`. Skills =
house conventions; package docs = API truth (they win on conflicts).

## Deeper reference

`.claude/skills/*/SKILL.md` (plus `examples.md` in the forms and tables
folders) are plain Markdown guides with concrete examples for each component —
`sh-tailwind-forms`, `sh-tailwind-tables`, `sh-tailwind-dialogs`, `sh-tailwind-popups`,
`sh-tailwind-actions`, `sh-frontend-data`, `sh-streamline-backend`. Read the
relevant one before building a screen.
