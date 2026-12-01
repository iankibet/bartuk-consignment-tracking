# PrepSaret integration inventory

Investigated 2026-11-13 (Africa/Nairobi). This is a read-only inventory of the local PrepSaret checkout, not a verification of production. Source paths below are relative to `/Users/mach/dev/sites/prepsaret`; `file:line` references identify the inspected local source. Existing uncommitted work was left in place. No application commands, migrations, workers, HTTP callbacks, or provider integrations were executed. Only schema metadata and course catalog records were read from the local database, using PDO without booting Laravel and a read-only transaction. No user records were queried. Environment variable names are documented; environment values, credentials, tokens and student data are omitted.

**Evidence notation:** source citations support code/configuration claims. Database observations are preserved as the query-result transcript in Appendix A (courses) and Appendix B (schema), with references to this report's lines. They describe the local database at inspection time; parity with production is **UNKNOWN**. Recommendations in section 8 are explicitly proposals, not implemented endpoints. A negative search is reported as **UNKNOWN / not found in inspected source**, not proof that an external service or production-only integration does not exist.

## 1. Stack

| Area | Confirmed local source | Evidence |
|---|---|---|
| Backend | PHP requirement `^8.4`; Laravel requirement `^12.0`; lockfile Laravel **12.53.0**. This source app is not Laravel 13. Actual production PHP/runtime and installed-vendor parity are **UNKNOWN**. | `composer.json:11`, `composer.json:23`, `composer.lock:2461` |
| Frontend | Blade/server-rendered public pages, Bootstrap and jQuery-oriented assets; Livewire dependency. Vue 3 dependencies exist, but the main app's Vue initialization is commented out. Inertia dependency/integration **UNKNOWN / not found** in the inspected manifests and entrypoint. | `DESIGN.md:67`, `composer.json:31`, `package.json:13`, `resources/js/app.js:7`, `resources/js/app.js:20` |
| Asset pipeline | Laravel Mix/Webpack; public CSS bundle includes vendored Bootstrap 5.2.3. NPM Bootstrap requirement is `^5.3.2`, so do not assume all screens use one version. | `webpack.mix.js:14`, `package.json:15` |
| Queue | Config fallback is synchronous; database, Redis and other connections are defined. Discourse jobs explicitly default to database connection and `integrations` queue. Worker deployment/health is **UNKNOWN**. | `config/queue.php:16`, `config/queue.php:31`, `config/queue.php:70`, `config/discourse.php:12`, `app/Jobs/SyncCommunityForumUser.php:27` |
| Cache / Redis | Cache fallback `file`; Redis configurable; database Redis client fallback `predis`, with separate default/cache logical connections. Actual production selections/availability **UNKNOWN**. Names include `CACHE_DRIVER`, `REDIS_CLIENT`, `REDIS_HOST`, `REDIS_PASSWORD`, `REDIS_DB`, `REDIS_CACHE_DB`. | `config/cache.php:21`, `config/cache.php:75`, `config/database.php:129` |
| Broadcasting | Default fallback `null`; Pusher, Redis, log and null connections configured via `BROADCAST_DRIVER` and `PUSHER_*`. Active production broadcasting **UNKNOWN**. | `config/broadcasting.php:18`, `config/broadcasting.php:31` |
| Storage | Local, public, media and profiles disks; S3 and Cloudflare R2 disks both use S3 driver. Default selected by `FILESYSTEM_DRIVER`, cloud by `FILESYSTEM_CLOUD`. Credentials/config names: `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_URL`, `AWS_ENDPOINT`; `CLOUDFLARE_R2_ACCESS_KEY_ID`, `CLOUDFLARE_R2_SECRET_ACCESS_KEY`, `CLOUDFLARE_R2_REGION`, `CLOUDFLARE_R2_BUCKET`, `CLOUDFLARE_R2_URL`, `CLOUDFLARE_R2_ENDPOINT`, `CLOUDFLARE_R2_USE_PATH_STYLE_ENDPOINT`. Provisioned buckets and runtime usage **UNKNOWN**. | `config/filesystems.php:16`, `config/filesystems.php:47`, `config/filesystems.php:117` |
| Database | Default config fallback MySQL (`DB_CONNECTION`); local MySQL read-only catalog/schema query succeeded. Production DB driver **UNKNOWN**. Separate `system_logs` connection uses SQLite. | `config/database.php:18`, `config/database.php:46`, `app/Models/SystemActionLog.php:9`; Appendix A/B |

## 2. Users and authentication

### Identity schema and boundaries

The original users migration declares an auto-incrementing ID via `$table->id()`, name, nullable email, phone, email/phone verification timestamps, password, role, permission ID, superadmin flag, activity/avatar/deactivation fields, status, remember token and timestamps. The current local schema confirms **unsigned bigint auto-increment `id`**, required `name`, nullable `email` and **nullable `phone`** (different from the original creation migration), unique required `username`, required `website_id`, and no `uuid` column. The complete current column/type/nullability transcript is in Appendix B. (`database/migrations/2014_10_12_000000_create_users_table.php:16`; `prepsaret-inventory.md:510`.)

Identity is website-scoped: email is lowercased/trimmed for lookup, queried with `website_id`, and ambiguous duplicates are rejected. Google subject uniqueness is checked within the same website. Use the immutable PrepSaret user ID as external identity and retain website context; email alone is not a safe cross-app account key. (`app/Services/UserService.php:18`, `app/Services/UserService.php:24`, `app/Services/UserService.php:35`; ID already used externally at `app/Repositories/CommunityForumRepo.php:872`.)

### Guards and login methods

- Default guard: `web` session guard with Eloquent User provider. Legacy `api` guard uses driver `token` with `hash=false`; this does not mean the actual API routes use that guard. (`config/auth.php:16`, `config/auth.php:38`, `config/auth.php:68`.)
- Password login resolves the current website, checks the password hash, allows active accounts and inactive clients (restricted profile flow), and applies device-session controls. Successful login alone therefore does not establish community eligibility. (`app/Http/Controllers/Auth/LoginController.php:47`, `app/Http/Controllers/Auth/LoginController.php:82`.)
- Google OAuth through Socialite: GET `/auth/google`, GET `/auth/google/callback`, POST `/auth/google/link`; callback binds website context and `google_sub`, and existing-account linking can require password proof. (`routes/web.php:117`, `app/Http/Controllers/Auth/GoogleAuthController.php:32`, `app/Http/Controllers/Auth/GoogleAuthController.php:44`, `app/Http/Controllers/Auth/GoogleAuthController.php:133`.)
- Sanctum is installed (locked **4.3.1**), User uses `HasApiTokens`, and GET `/api/user` uses `auth:sanctum`. The API group also includes Sanctum stateful middleware. A general-purpose bearer-token login/issuance API is **UNKNOWN / not found** in the inspected auth routes/controllers; do not mistake package installation for a complete external-app auth contract. Passport installation/integration is **UNKNOWN / not found** in `composer.json`. (`composer.lock:2836`, `app/Models/User.php:34`, `routes/api.php:23`, `app/Http/Kernel.php:54`, `composer.json:10`.)
- OTP: middleware checks a `needs_otp` session flag and redirects to `user/otp`; a working issuer/verifier route/controller was not found. OTP login support is **UNKNOWN**, not confirmed by this leftover check. (`app/Http/Middleware/AuthMenus.php:83`.)
- Another one-use cross-website login mechanism exists specifically for **administrator impersonation of tutors**: random 32-byte token, stored SHA-256 hash, two-minute lifetime, target-website checks, transaction/row lock, record deletion on consume, then tutor session login. It is not a general community SSO endpoint. (`app/Services/TutorImpersonationHandoffService.php:12`, `app/Services/TutorImpersonationHandoffService.php:32`, `app/Http/Controllers/Auth/TutorImpersonationHandoffController.php:13`.)

### Existing DiscourseConnect SSO

Routes are GET `/user/community` (launch), GET `/user/community/discourse-connect` (identity-provider response), and POST `/user/community/join`. They inherit authenticated web/member routing, explicitly remove subscription and standard verified middleware, then enforce community eligibility in the repository (which itself requires verified email). (`routes/user/community.route.php:6`, `routes/web.php:129`, `routes/web.php:134`, `app/Repositories/CommunityForumRepo.php:901`.)

Launch checks eligibility and redirects to the configured forum's `/session/sso` with `return_path`; the default directory is `/available-channels`, with authorized joined channel paths supported. Connect validates `sso` and 64-character `sig`, verifies SHA-256 HMAC over the encoded payload, strictly decodes base64, checks nonce presence/type/length, validates the callback origin/path, then signs the response to `/session/sso_login`. The nonce is echoed; PrepSaret's Connect validator does not itself persist a nonce consumption record. (`app/Http/Controllers/User/CommunityController.php:13`, `app/Http/Controllers/User/CommunityController.php:57`, `app/Repositories/CommunityForumRepo.php:457`, `app/Repositories/CommunityForumRepo.php:473`, `app/Repositories/CommunityForumRepo.php:945`.)

Exact outbound identity fields: `nonce`, string `external_id` = User ID, `email`, `name`, `username` (fallback `prepsaret-<id>`), comma-delimited `groups`, `add_groups`, `remove_groups`, string boolean `moderator`, and `suppress_welcome_message=true`. Phone, password and avatar are not included in this field builder. Managed group removals repair obsolete/manual memberships. (`app/Repositories/CommunityForumRepo.php:864`.)

Configuration names: `DISCOURSE_ENABLED`, `COMMUNITY_LAUNCH_MODE`, `DISCOURSE_URL`, `DISCOURSE_CONNECT_SECRET`, `DISCOURSE_BRIDGE_SECRET`, `DISCOURSE_API_KEY`, `DISCOURSE_API_USERNAME`, `DISCOURSE_TIMEOUT`, `DISCOURSE_SYNC_QUEUE`, `DISCOURSE_QUEUE_CONNECTION`, `DISCOURSE_MEMBER_GROUP`, `DISCOURSE_GLOBAL_MODERATOR_GROUP`, `DISCOURSE_SPACE_GROUP_PREFIX`. Safe source defaults disable the integration/launch. Database-backed operational settings can override enabled/mode/timeout; actual production enablement is **UNKNOWN**. (`config/discourse.php:4`, `app/Repositories/CommunityForumRepo.php:29`.)

## 3. Courses and products

| Entity | Meaning and identity | Evidence |
|---|---|---|
| `Course` / `courses` | Exam-prep course; numeric ID, name, non-unique-by-creation-schema slug, status, course type/subtype and visibility fields. Landing resolution explicitly supports shared slugs; use IDs as integration keys. | `database/migrations/2024_03_11_103735_create_courses_table.php:14`, `app/Models/Core/Course.php:21`, `app/Models/Core/Course.php:64` |
| `CourseType` / `course_types` | Course group, with name/slug/status and many courses; can own a group forum channel. | `app/Models/Core/CourseType.php:8`, `app/Models/Core/CourseType.php:15`, `app/Models/Core/CourseType.php:26` |
| `Plan` / `plans` | Purchasable offer, linked to course and optionally subject; amount, billing type, period, status, slug. Checkout token is `<stored slug>-<ID>`, with ambiguity checks for old slug-only URLs. | `app/Models/Core/Plan.php:20`, `app/Models/Core/Plan.php:22`, `app/Models/Core/Plan.php:53` |
| `PlanItem` / `plan_items`, plan features | Subjects/features copied into subscription entitlement rows on paid activation; custom plans may derive subjects from selected cart or retained items. | `app/Services/PaidSubscriptionActivationService.php:200`, `app/Services/PaidSubscriptionActivationService.php:244`, `app/Services/PaidSubscriptionActivationService.php:272` |
| `UserCourse` / `user_courses` | Course/subject/chapter/lesson/quiz progress tracking; not the canonical proof of paid access. | `app/Models/Core/UserCourse.php:15`; actual entitlement query `app/Support/SubjectAccessResolver.php:31` |

**Actual current local catalog:** 351 courses, 329 with `status=1`; all rows, including inactive/archived records, are reproduced in Appendix A with ID, slug, name, raw status and active flag. This is not a seeder-derived guess and is not represented as the live production catalog. (`prepsaret-inventory.md:146`; active status mapping `app/Repositories/StatusRepository.php:48`.)

Listing choices: for a raw integration inventory use `SELECT id, slug, name, status FROM courses ORDER BY id`. For public discovery, the existing Eloquent scope is `Course::query()->publiclyListed()` (visibility public plus active status). Purchasability additionally depends on plan availability, subject mapping, course status and coming-soon state. Models can apply assignment-access global scope, so explicitly choose the authenticated service's authorization context rather than accidentally exporting an admin's scoped list. (`app/Models/Core/Course.php:57`, `app/Models/Core/Plan.php:53`, `app/Models/Concerns/ChecksAssignmentAccess.php:11`.)

## 4. Access and eligibility

### Paid purchase, current learning access, and forum access are different

**Purchase storage:** `subscriptions` stores user/plan/course, expiry/status and access-replacement marker; `subscription_items` stores user/plan/subscription/course and subject/feature entitlements. `plan_payments` stores subscription/user/plan/course IDs, payment method, amount, unique nullable reference, numeric status and `is_paid`; later model handling also writes transaction fee/net amount and renewal metadata. No separate canonical `orders`/`enrollments` flow was confirmed; the observed purchase flow uses these entities. (`app/Models/Core/Subscription.php:19`, `app/Models/Core/SubscriptionItem.php:15`, `database/migrations/2024_03_11_111439_create_plan_payments_table.php:14`, `app/Models/Core/PlanPayment.php:94`, `app/Services/SubscriptionRenewalService.php:53`.)

**Payment completion:** `PaidSubscriptionActivationService::completeVerifiedFirstPurchasePayment()` locks payment in a transaction, marks it paid if needed, activates/rebuilds the subscription and entitlement items, and runs optional notification side effects afterward. Renewal uses `SubscriptionRenewalService`, row locking and `renewal_applied_at` to prevent duplicate extension. Admin manual marking is a separate path that directly saves paid flags and extends expiry. Therefore observing only a Stripe return handler misses other payment writes. (`app/Services/PaidSubscriptionActivationService.php:19`, `app/Services/PaidSubscriptionActivationService.php:62`, `app/Services/SubscriptionRenewalService.php:16`, `app/Services/SubscriptionRenewalService.php:37`, `app/Http/Controllers/Admin/Planpayments/PlanPaymentsController.php:31`.)

**Canonical learning access:** `SubjectAccessResolver::resolve()` requires a user, available active subject, active entitlement item belonging to that user/subject, active parent subscription with `expiry_date > now()`, and active parent course. Normally subscription course must match the subject's mapped courses; subject IDs 5772 and 5765 are explicit exceptions. It returns allowed/expired, subscription ID, course/course ID and renewal URL. `SubscriptionRepo::resolveActiveSubjectSubscriptionContext()` is a related boolean/context resolver; `isCourseSubscriptionActive()` delegates to it. These are subject-level checks, not a single universal course-access function. (`app/Support/SubjectAccessResolver.php:10`, `app/Support/SubjectAccessResolver.php:13`, `app/Support/SubjectAccessResolver.php:31`, `app/Repositories/SubscriptionRepo.php:24`, `app/Repositories/SubscriptionRepo.php:68`.)

`User::hasActiveSubscription()` checks only active status, not course or expiry; `User::courses()` joins subscription items without an active/expiry predicate. Neither alone is a correct access-snapshot query. `Subscription::contentAvailable()` checks content availability but does not itself enforce ownership, active subscription status or expiry. (`app/Models/User.php:414`, `app/Models/User.php:505`, `app/Models/Core/Subscription.php:35`.)

**Expiry:** the queued expiry job changes elapsed active subscriptions and their items to expired; scheduled every two hours. Client middleware also expires elapsed subscriptions. The subject resolver independently enforces the timestamp, so it need not wait for that job for denial. Subscription model saves synchronize item status; item saves inherit parent status. Trial chapter access has a separate active-trial check and only permits trial chapters when no subscription is valid. (`app/Jobs/ExpireSubscriptionPlans.php:27`, `app/Console/Kernel.php:33`, `app/Http/Middleware/CheckSubscription.php:76`, `app/Support/SubjectAccessResolver.php:44`, `app/Models/Core/Subscription.php:43`, `app/Models/Core/SubscriptionItem.php:17`, `app/Repositories/SubscriptionRepo.php:30`.)

**Numeric statuses:** subscriptions/common: inactive 0, active 1, suspended 2, deleted 3, expired 4. Course/post active/published is 1, draft/inactive 0, scheduled 2, deleted/archived 3. Course payments: pending 0, paid 1, cancelled 2, failed 3. Do not use the unrelated string `PaymentStatus` enum as the plan-payment schema. (`app/Repositories/StatusRepository.php:25`, `app/Repositories/StatusRepository.php:36`, `app/Repositories/StatusRepository.php:48`, `app/Repositories/StatusRepository.php:84`, `app/Enums/PaymentStatus.php:5`.)

**Existing forum policy:** `CommunityForumRepo::getEligibleSpaces()` selects payment history with `status=paid` **and** `is_paid=1` and non-null course ID, without requiring a current subscription, checking amount, or checking expiry. It maps courses to group IDs and course/group/legacy spaces. Account must be active, verified, client/admin and not explicitly forum-revoked; launch mode must permit the user. Global moderators receive all spaces; assigned admin moderators have their own branch. Learners receive active spaces or the frozen admitted cohort of inactive spaces, excluding archived spaces. Eligibility does not automatically join the channel: desired groups also consider explicit join intent and provisioned remote resources. (`app/Repositories/CommunityForumRepo.php:296`, `app/Repositories/CommunityForumRepo.php:334`, `app/Repositories/CommunityForumRepo.php:901`, `app/Repositories/CommunityForumRepo.php:908`.)

### Refunds, chargebacks, reversals, and revocation

- **UNKNOWN / not found:** automatic course-payment refund, partial refund, dispute/chargeback, reversal ingestion, and their entitlement-revocation semantics. The observed numeric payment mapping has no refund/dispute state, and the inspected payment routes use checkout callbacks. The separate string enum has `refunded`, but that is not evidence of course-refund processing. (`app/Repositories/StatusRepository.php:84`, `routes/client/courses/courses.route.php:16`, `routes/client/subscriptions/subscriptions.route.php:9`, `app/Enums/PaymentStatus.php:12`, `app/Services/SocialShareService.php:5`.)
- Deleting a plan payment in admin calls `delete()` without changing subscription entitlement rows in that handler. The community observer queues a resync on deletion; forum eligibility then depends on remaining qualifying payments. Inference: deleting/changing one payment removes that proof for forum access, but another paid record can preserve eligibility, and learning access can remain. (`app/Http/Controllers/Admin/Planpayments/PlanPaymentsController.php:213`, `app/Observers/CommunityForumObserver.php:49`, `app/Repositories/CommunityForumRepo.php:306`, `app/Support/SubjectAccessResolver.php:44`.)
- Explicit forum revocation is represented by user `community_forum_revoked_at` (plus actor/reason in local schema); this fails eligibility irrespective of paid history. Account deactivation also sets inactive status and expires subscriptions via `UserService::deactivate()`. Expiring a subscription alone does **not** remove historical-payment forum eligibility. (`app/Repositories/CommunityForumRepo.php:901`, `app/Services/UserService.php:98`; `prepsaret-inventory.md:510`; `app/Repositories/CommunityForumRepo.php:306`.)

## 5. Events and integrations

| Surface | Existing behavior | Evidence |
|---|---|---|
| GET `/api/user` | `auth:sanctum`, returns User model directly. An external app consuming this in production is **UNKNOWN**. Use a minimal explicit identity DTO for a new integration, not an assumption that every non-hidden model field is suitable. | `routes/api.php:23`, `app/Models/User.php:96` |
| POST `/api/user/community/bridge` | Throttle 120/minute plus API group throttle. HMAC-authenticated server request, not ordinary bearer login. Supports `directory`, `join`, `leave`, accepts signed string `external_id`; directory returns safe channel metadata, writes return confirmed flag with 200/202; no-store responses. | `routes/api.php:7`, `app/Providers/RouteServiceProvider.php:41`, `app/Http/Controllers/User/CommunityController.php:39` |
| Bridge signature | Headers `X-Community-Timestamp`, `X-Community-Nonce`, `X-Community-Signature`; secret length >=32, timestamp skew <=120s, hex nonce 32–64 chars, signature length 64. Canonical string is timestamp, nonce, method, slash-prefixed request path, SHA-256 body hash joined with newlines; HMAC SHA-256 plus constant-time comparison; cache nonce add with 300s retention prevents replay. | `app/Repositories/CommunityForumRepo.php:392` |
| Discourse outbound sync | Authenticated HTTP with `Api-Key`/`Api-Username`, signed SSO payload, managed groups and remote logout/revocation. This is application API synchronization, not a general payment/refund webhook contract. | `app/Repositories/CommunityForumRepo.php:847`, `app/Repositories/CommunityForumRepo.php:885`, `app/Repositories/CommunityForumRepo.php:607` |
| Model observers | `CommunityForumObserver` registered for PlanPayment, User, Course and CourseType; created/updated/deleted/restored paths queue recalculation. Payment updates watch user/course/status/is_paid; account updates watch identity/status/role/revocation. Subscription/item status propagation is in model boot hooks, not this observer registration. | `app/Providers/AppServiceProvider.php:103`, `app/Observers/CommunityForumObserver.php:15`, `app/Observers/CommunityForumObserver.php:29`, `app/Models/Core/Subscription.php:43`, `app/Models/Core/SubscriptionItem.php:17` |
| Recovery | Forum user jobs dispatched after commit; hourly `community:reconcile` scheduled. Actual worker/scheduler uptime **UNKNOWN**. | `app/Repositories/CommunityForumRepo.php:686`, `app/Console/Kernel.php:51` |
| Presence outbound signing | POST `/ping` sends JSON signed using HMAC SHA-256 over `timestamp + '.' + body`, headers `x-presence-timestamp` and `x-presence-signature`. It includes user/device/activity context; this is a different signing contract from the forum bridge. | `app/Services/PresenceWorkerService.php:14` |
| Rocket.Chat | Legacy `SendRocketChatNotification` job remains, but `handle()` is intentionally empty and does not contact the retired service. Do not infer a working outbound webhook from its name/comment. | `app/Jobs/SendRocketChatNotification.php:37` |
| Payment provider callbacks | Stripe confirm path retrieves Checkout Session and PaymentIntent, then invokes first-purchase/renewal services when session status is complete. No verified inbound refund webhook or outbound community payment/refund webhook was located: **UNKNOWN**. Checkout choices include PayPal, Stripe and wallet. | `app/Repositories/StripeRepo.php:141`, `app/Repositories/StripeRepo.php:211`, `app/Http/Controllers/Client/Courses/CoursesController.php:481` |

## 6. Notifications and roles

`sendGeneralNotification2()` dispatches `SendNotifications` (or dispatches synchronously when requested). The job resolves `NotificationMessage` by slug and sends `GeneralNotification2`; that notification selects mail according to template/user preference and database delivery, with website-aware branding. New templates belong in `UpdateNotificationMessages` (command `app:update-notification-messages`, optional slug filter, update-or-create persistence). (`app/Repositories/helperrepo.php:894`, `app/Jobs/SendNotifications.php:39`, `app/Jobs/SendNotifications.php:108`, `app/Notifications/GeneralNotification2.php:42`, `app/Console/Commands/UpdateNotificationMessages.php:11`, `app/Console/Commands/UpdateNotificationMessages.php:707`.)

Roles are `client`, `tutor`, `admin` in the original/current user schema; no separate generic staff role was confirmed. RoleRepository loads `storage/app/system/roles.json`, selects a role section and authorizes route paths; the member middleware invokes it. API paths are explicitly bypassed by RoleRepository, so API authorization must be explicit and cannot rely on this route-list check. Granular `User::isAllowedTo()` uses permission JSON/wildcard and a superadmin check. **Risk:** inspected code uses both `is_superadmin` and `is_super_admin`; current local schema contains the former. Effective alias/bypass behavior is **UNKNOWN** and should be resolved before mapping staff capabilities. (`database/migrations/2014_10_12_000000_create_users_table.php:24`, `app/Repositories/RoleRepository.php:43`, `app/Http/Middleware/AuthMenus.php:81`, `app/Models/User.php:254`; `prepsaret-inventory.md:510`.)

Forum global/moderator grants are explicit assignments, not automatically every administrator; global moderator check requires admin role and eligible account, and moderator assignment validates active verified admins. Admin writes are covered in the member middleware group by `LogAdminWriteActions`; it handles POST/PUT/PATCH/DELETE and writes via SystemActionLog's `system_logs` connection. New API admin writes would need deliberate inclusion because the API middleware group does not include that audit middleware. (`app/Repositories/CommunityForumRepo.php:450`, `app/Repositories/CommunityForumRepo.php:931`, `app/Http/Kernel.php:47`, `app/Http/Middleware/LogAdminWriteActions.php:19`, `app/Models/SystemActionLog.php:9`.)

## 7. Branding and existing community UI

- Design authority: root `DESIGN.md`; navy `#002a77`, interactive blue `#045ff0`, yellow `#ffd648`, green `#17d888`; self-hosted Nunito Sans, with Lexend/Tiempos for established treatments. (`DESIGN.md:13`, `DESIGN.md:25`.)
- Seeded website brand differs from the design palette: primary `#154398`, secondary `#f8c315`, tertiary `#17d888`. Treat these as seeded settings, not proof of current database/production theme values. (`database/seeders/WebsiteSeeder.php:33`.)
- Seed default name `PrepSaret`, tagline “Gear up for academic excellence.”; environment names `APP_NAME`, `MAIL_FROM_NAME`, `APPLICATION_URL`. Laravel app-name fallback itself is `Laravel`; actual deployment values **UNKNOWN / intentionally not disclosed**. (`database/seeders/WebsiteSeeder.php:18`, `database/seeders/WebsiteSeeder.php:28`, `config/app.php:16`.)
- Seed logo paths: `public/img/white-yellow-logo.png` (dark background), `public/img/prepsaret-black-blue.png` (light background), `public/img/favicon.png`. Front navigation renders the website record's dark-background logo through `assetUrl()`, so assets can be website-specific. (`database/seeders/WebsiteSeeder.php:23`, `resources/views/layouts/front/front-nav-stacked.blade.php:85`.)
- Public hostnames present in source: `prepsaret.com` (website/media defaults), `forum.prepsaret.com` (Discourse default). Their current DNS/deployment and configured production overrides are **UNKNOWN**; no production network check was made. (`database/seeders/WebsiteSeeder.php:20`, `config/filesystems.php:32`, `config/discourse.php:6`.)
- Client course UI shows community channel controls and Telegram channels; forum navigation uses `/user/community?channel=<id>` and join uses POST `/user/community/join`. Admin menu has Community / Forum Channels / Telegram Channels. (`resources/views/core/client/courses/view.blade.php:136`, `resources/views/core/client/courses/channel-action.blade.php:7`, `storage/app/system/roles.json:1660`.)

## 8. Proposed addition points (not implemented)

The following is a proposed minimal integration layout based on the existing routing, identity and transaction conventions; endpoint names and new files do not currently exist. The separate Community app should issue its own Sanctum bearer tokens after a server-to-server exchange. PrepSaret remains the authority for identity and access; avoid sharing its browser session or using its full User JSON as the contract. Existing foundations: authenticated directory-derived web routes, independent API registration and current Discourse identity fields. (`routes/web.php:129`, `app/Providers/RouteServiceProvider.php:41`, `routes/api.php:23`, `app/Repositories/CommunityForumRepo.php:864`.)

### One-time login code

Proposed files:

- **Extend** `routes/user/community.route.php` and `app/Http/Controllers/User/CommunityController.php` with POST `/user/community/login-code` for the authenticated issuer. Keep code issuance independent of Discourse's enabled/launch switches; explicitly check active account, verification, role and intended website. Current controller is the nearest community/user boundary; password login permits inactive clients, so auth middleware alone is insufficient. (`routes/user/community.route.php:6`, `app/Http/Controllers/User/CommunityController.php:11`, `app/Http/Controllers/Auth/LoginController.php:56`.)
- **Extend** `routes/api.php` for POST `/api/user/community/exchange`, invoking an explicitly named exchange action in that same controller; add a focused `app/Services/CommunityLoginCodeService.php`, `app/Models/Core/CommunityLoginCode.php`, and migration under `database/migrations/` for hashed code, user ID, website/audience, expiry and atomic consume state. These proposed files have a concrete one-use credential responsibility. Follow the existing random-token/hash/two-minute/row-lock pattern, but do not reuse the tutor impersonation table or grant impersonation rights. Validate allowlisted return URI and bind state/audience; require authenticated server exchange (or a reviewed PKCE design), rate-limit, recheck account state, return no-store minimal identity. (`app/Services/TutorImpersonationHandoffService.php:12`, `app/Services/TutorImpersonationHandoffService.php:32`, `app/Repositories/CommunityForumRepo.php:392`.)
- **Extend** `app/Providers/RouteServiceProvider.php` for dedicated issuer/exchange limiters and `storage/app/system/roles.json` for permitted role route entries. API authorization must still be implemented explicitly. Add `config/community.php` and append only safe new configuration examples at the bottom of `.env.example`; production values remain user-managed. (`app/Providers/RouteServiceProvider.php:57`, `app/Repositories/RoleRepository.php:43`, `AGENTS.md:25`, `AGENTS.md:33`.)

### Access snapshot

Proposed POST `/api/user/community/access-snapshot` in `routes/api.php`, an action in `User/CommunityController.php`, and a focused `app/Services/CommunityAccessService.php` shared by the snapshot and event builder. Authenticate the external server and bind the requested user to its authorized website/audience; return only user ID, explicit eligibility policy/version, eligible course IDs and necessary expiry/revision information. Do not expose arbitrary-user access through a user bearer token. Existing signed bridge and identity/entitlement queries provide implementation patterns. (`app/Repositories/CommunityForumRepo.php:392`, `app/Services/UserService.php:24`, `app/Support/SubjectAccessResolver.php:31`.)

**Policy decision required before implementation:** choose historical paid-course membership (current forum policy), current learning entitlement, or return separately named fields for both. Do not silently collapse them. For current access, account status plus active/unexpired subscription/item and content checks are needed; standalone subject purchases and special subject mappings mean that a course ID alone may not imply full-course access. Prefer reusing/refactoring the existing checks into this service only as needed to avoid divergent rules. For historic paid-course access, preserve the paid/is_paid conditions and explicit revocation policy; decide whether to retain existing launch/space/join concepts in the new app. (`app/Repositories/CommunityForumRepo.php:296`, `app/Support/SubjectAccessResolver.php:10`, `app/Support/SubjectAccessResolver.php:44`, `app/Models/Core/Plan.php:63`.)

### Signed payment/refund delivery

Proposed files: a focused `app/Observers/CommunityAccessObserver.php` registered in `app/Providers/AppServiceProvider.php`, a queued `app/Jobs/SendCommunityWebhook.php`, and a durable outbox model/migration (for example `CommunityWebhookDelivery`). Extend proposed `config/community.php` / `.env.example` for destination and dedicated signing configuration. Preserve the existing Discourse observer. Observe or explicitly enqueue after-commit events from all relevant writes, including admin manual payment paths; capture user/course changes as well as paid status. Existing observer registration and after-commit job dispatch are the nearby patterns. (`app/Providers/AppServiceProvider.php:103`, `app/Observers/CommunityForumObserver.php:29`, `app/Repositories/CommunityForumRepo.php:686`, `app/Http/Controllers/Admin/Planpayments/PlanPaymentsController.php:63`.)

For a durable transactionally consistent outbox, also touch `PaidSubscriptionActivationService`, `SubscriptionRenewalService` and manual payment/subscription mutation paths as necessary so the outbox reflects the **completed entitlement transaction**, not a payment-save intermediate state. Include stable event ID, schema version, user/course IDs, occurred-at and access revision; sign the exact body with a timestamp and dedicated secret, use idempotent retries and bounded timeout, and let the consumer reconcile against the snapshot. Reuse the *pattern* of HMAC helpers, not Discourse or presence secrets. (`app/Services/PaidSubscriptionActivationService.php:28`, `app/Services/SubscriptionRenewalService.php:23`, `app/Http/Controllers/Admin/Planpayments/PlanPaymentsController.php:47`, `app/Services/PresenceWorkerService.php:33`.)

A refund webhook cannot honestly be added as a notification-only hook today: first define persisted course-refund/reversal states, provider verification/idempotency and their subscription/access effects. Proposed provider inbound endpoints would go in `routes/api.php` with controllers under a matching integration module; the refund-domain service/model/migration should be designed after the policy is agreed. If eligibility is expiry-based, also cover `ExpireSubscriptionPlans`, subscription/item changes and account revocation, and schedule reconciliation in `app/Console/Kernel.php`; payment-only events cannot describe all access changes. (`app/Repositories/StatusRepository.php:84`, `app/Jobs/ExpireSubscriptionPlans.php:27`, `app/Models/Core/Subscription.php:43`, `app/Services/UserService.php:98`, `app/Console/Kernel.php:51`.)

### Repository conventions for that future work

Keep changes on master/feature branch and local; no push, main-branch edits or deployment. Register every route in roles.json and preserve route/controller hierarchy; new auto-increment tables start at >=5500 with driver-aware migrations; use lowercase string enums for new statuses without gratuitously migrating legacy numeric callers. Preserve admin write audit coverage, add responsibility comments to touched PHP/JS functions, use the smallest necessary abstractions, and never edit production `.env`. New notification slugs use the established helper/template flow. Any UI work must additionally follow DESIGN/SEO and shared components. These are implementation constraints, not actions performed during this investigation. (`AGENTS.md:9`, `AGENTS.md:16`, `AGENTS.md:25`, `AGENTS.md:33`, `AGENTS.md:46`, `AGENTS.md:50`, `AGENTS.md:94`, `AGENTS.md:103`, `AGENTS.md:124`, `AGENTS.md:136`, `AGENTS.md:139`.)

## Appendix A — local course query evidence

Read-only observation on 2026-11-13. PDO connected only after confirming a loopback MySQL configuration. Laravel was not booted. Commands: `SET SESSION TRANSACTION READ ONLY`; begin transaction; `SHOW COLUMNS FROM users`; the SELECT below; rollback. This transcript contains only course catalog values. Production parity is UNKNOWN. Schema/source interpretation: `database/migrations/2024_03_11_103735_create_courses_table.php:14`, `app/Repositories/StatusRepository.php:48`.

```sql
SELECT id, slug, name, status FROM courses ORDER BY id;
```

The rows below are the preserved query result; Active is derived solely as `status = 1`, not public listing or checkout eligibility.

| ID | Slug | Name | Status | Active |
|---:|---|---|---:|---|
| 5500 | ged-test-prep | Ged Test Prep | 1 | yes |
| 5501 | shrm-scp-test-prep | SHRM-SCP Test Prep | 1 | yes |
| 5502 | shrm-cp-test-prep | SHRM-CP Test Prep | 1 | yes |
| 5503 | pmp-test-prep | PMP Test Prep | 1 | yes |
| 5504 | 220-1201-comptia-a-exam-core-1 | 220-1201 - CompTIA  A+ Exam Core 1 | 1 | yes |
| 5505 | 220-1202-comptia-a-exam-core-2 | 220-1202 - CompTIA A+ Exam Core 2 | 1 | yes |
| 5506 | comptia-securityx-cas-005 | CompTIA SecurityX CAS-005 | 1 | yes |
| 5507 | sphr-practice-test | SPHR Practice Test | 1 | yes |
| 5508 | phr-practice-test | PHR Practice Test | 1 | yes |
| 5509 | comptia-cloud-essentials-clo-002-prep-test | CompTIA Cloud Essentials+ CLO-002 | 1 | yes |
| 5510 | comptia-network-n10-009-practice-test | CompTIA Network+ N10-009 | 1 | yes |
| 5511 | comptia-security-sy0-701 | CompTIA Security+ SY0-701 | 1 | yes |
| 5512 | comptia-data-da0-001 | CompTIA Data + DA0-001 | 1 | yes |
| 5513 | comptia-pentest-pt0-003 | CompTIA Pentest+ | 1 | yes |
| 5514 | comptia-linux-xk0-006 | CompTIA Linux+ XK0-006 | 1 | yes |
| 5515 | comptia-cysa-cso-003 | CompTIA CySA+ CSO-003 | 1 | yes |
| 5516 | gphr-practice-test | GPHR Practice Test | 1 | yes |
| 5517 | comptia-datasys-ds0-001 | CompTIA DataSys+ DS0-001 | 1 | yes |
| 5518 | comptia-tech-fc0-u71 | CompTIA Tech+ FC0-U71 | 1 | yes |
| 5519 | comptia-cloud-cv0-004 | CompTIA Cloud+ CV0-004 | 1 | yes |
| 5520 | comptia-server-sk0-005 | CompTIA Server+ SK0-005 | 1 | yes |
| 5521 | comptia-project-pk0-005 | CompTIA Project+ PK0-005 | 0 | no |
| 5522 | business-education-content-knowledge-5101 | Business Education: Content Knowledge (5101) | 1 | yes |
| 5523 | elementary-education-multiple-subjects-5001 | Elementary Education: Multiple Subjects (5001) | 1 | yes |
| 5524 | physical-education-content-knowledge-5091 | Physical Education: Content Knowledge (5091) | 1 | yes |
| 5525 | core-academic-skills-for-educators-reading-5713 | Core Academic Skills for Educators: Reading (5713) | 3 | no |
| 5526 | elementary-education-multiple-subjects-7001 | Elementary Education: Multiple Subjects (7001) | 1 | yes |
| 5527 | school-librarian-5312 | School Librarian (5312) | 1 | yes |
| 5528 | core-academic-skills-for-educators-mathematics-5733 | Core Academic Skills for Educators: Mathematics (5733) | 0 | no |
| 5529 | health-and-physical-education-content-knowledge-5857 | Health and Physical Education: Content Knowledge (5857) | 1 | yes |
| 5530 | biology-5236 | Biology (5236) | 1 | yes |
| 5531 | core-academic-skills-for-educators-writing-5723 | Core Academic Skills for Educators: Writing (5723) | 3 | no |
| 5532 | middle-school-mathematics-5164 | Middle School Mathematics (5164) | 1 | yes |
| 5533 | core-academic-skills-for-educators-combined-test-5752 | Core Academic Skills for Educators: Combined Test (5752) | 1 | yes |
| 5534 | general-science-5436 | General Science (5436) | 1 | yes |
| 5535 | fundamental-subjects-content-knowledge-5511 | Fundamental Subjects: Content Knowledge (5511) | 1 | yes |
| 5536 | middle-school-science-5442 | Middle School Science (5442) | 1 | yes |
| 5537 | speech-language-pathology-5331 | Speech-Language Pathology (5331) | 1 | yes |
| 5538 | parapro-assessment-1755 | ParaPro Assessment (1755) | 1 | yes |
| 5539 | early-childhood-education-5025 | Early Childhood Education (5025) | 1 | yes |
| 5540 | sphri-prep | SPHRi Prep | 1 | yes |
| 5541 | economics-5911 | Economics (5911) | 1 | yes |
| 5542 | principles-of-learning-and-teaching-5622 | Principles of Learning and Teaching (5622) | 1 | yes |
| 5543 | school-leaders-licensure-assessment-6990 | School Leaders Licensure Assessment (6990) | 1 | yes |
| 5544 | middle-school-english-language-arts-5047 | Middle School English Language Arts (5047) | 1 | yes |
| 5545 | hiset-prep | HiSET Prep | 1 | yes |
| 5546 | elementary-education-ckt-7811 | Elementary Education CKT (7811) | 1 | yes |
| 5547 | elementary-education-assessment-5006 | Elementary Education Assessment (5006) | 1 | yes |
| 5548 | social-sciences-and-history | Social Sciences and History | 1 | yes |
| 5549 | american-government | American Government | 1 | yes |
| 5550 | elementary-education-5901 | Elementary Education (5901) | 1 | yes |
| 5551 | principles-of-learning-and-teaching-prek-12-5625 | Principles of Learning and Teaching: PreK-12 (5625) | 1 | yes |
| 5552 | principles-of-learning-and-teaching-grades-5-9-5623 | Principles of Learning and Teaching: Grades 5-9 (5623) | 1 | yes |
| 5553 | praxis-mathematics-5165 | Praxis Mathematics (5165) | 1 | yes |
| 5554 | history-of-the-united-states-i-early-colonization-to-1877 | History of the United States I: Early Colonization to 1877 | 1 | yes |
| 5555 | history-of-the-united-states-ii-1865-to-the-present | History of the United States II: 1865 to the Present | 1 | yes |
| 5556 | human-growth-and-development | Human Growth and Development | 1 | yes |
| 5557 | music-content-knowledge-5113 | Music: Content Knowledge (5113) | 1 | yes |
| 5558 | special-education-foundational-knowledge-5355 | Special Education: Foundational Knowledge (5355) | 1 | yes |
| 5559 | introductory-psychology | Introductory Psychology | 1 | yes |
| 5560 | introduction-to-educational-psychology | Introduction to Educational Psychology | 1 | yes |
| 5561 | introductory-sociology | Introductory Sociology | 1 | yes |
| 5562 | principles-of-learning-and-teaching-grades-7-12-5624 | Principles of Learning and Teaching: Grades 7-12 (5624) | 1 | yes |
| 5563 | principles-of-macroeconomics | Principles of Macroeconomics | 1 | yes |
| 5564 | principles-of-microeconomics | Principles of Microeconomics | 1 | yes |
| 5565 | western-civilization-i-ancient-near-east-to-1648 | Western Civilization I: Ancient Near East to 1648 | 1 | yes |
| 5566 | western-civilization-ii-1648-to-the-present | Western Civilization II: 1648 to the Present | 1 | yes |
| 5567 | financial-accounting | Financial Accounting | 1 | yes |
| 5568 | introductory-business-law | Introductory Business Law | 1 | yes |
| 5569 | principles-of-management | Principles of Management | 1 | yes |
| 5570 | principles-of-marketing | Principles of Marketing | 1 | yes |
| 5571 | natural-sciences | Natural Sciences | 1 | yes |
| 5572 | information-systems | Information Systems | 1 | yes |
| 5573 | biology | Biology | 1 | yes |
| 5574 | college-mathematics | College Mathematics | 1 | yes |
| 5575 | teaching-reading-elementary-5205 | Teaching Reading: Elementary (5205) | 1 | yes |
| 5576 | american-literature | American Literature | 1 | yes |
| 5577 | humanities | Humanities | 1 | yes |
| 5578 | english-literature | English Literature | 1 | yes |
| 5579 | analyzing-and-interpreting-literature | Analyzing and Interpreting Literature | 1 | yes |
| 5580 | social-studies-5581 | Social Studies 5581 | 1 | yes |
| 5581 | college-algebra | College Algebra | 1 | yes |
| 5582 | student-counselor-5422 | Student Counselor (5422) | 1 | yes |
| 5583 | precalculus | Precalculus | 1 | yes |
| 5584 | calculus | Calculus | 1 | yes |
| 5585 | college-composition | College Composition | 1 | yes |
| 5586 | college-composition-modular | College Composition Modular | 1 | yes |
| 5587 | chemistry | Chemistry | 1 | yes |
| 5588 | health-education-5551 | Health Education (5551) | 1 | yes |
| 5589 | special-education-early-childhood-early-intervention-5692 | Special Education: Early Childhood/Early Intervention (5692) | 1 | yes |
| 5590 | elementary-education-content-knowledge-5018 | Elementary Education: Content Knowledge (5018) | 1 | yes |
| 5591 | elementary-education-curriculum-instruction-and-assessment-5017 | Elementary Education: Curriculum, Instruction, and Assessment (5017) | 1 | yes |
| 5592 | german-language-levels-1-and-2 | German Language: Levels 1 and 2 | 1 | yes |
| 5593 | spanish-language-levels-1-and-2 | Spanish Language: Levels 1 and 2 | 1 | yes |
| 5594 | french-language-levels-1-and-2 | French Language: Levels 1 and 2 | 1 | yes |
| 5595 | spanish-with-writing-levels-1-and-2 | Spanish with Writing: Levels 1 and 2 | 1 | yes |
| 5596 | educational-leadership-administration-and-supervision-5412 | Educational Leadership: Administration and Supervision (5412) | 1 | yes |
| 5597 | praxis-school-superintendent-assessment-ssa-6991 | Praxis School Superintendent Assessment (SSA) (6991) | 1 | yes |
| 5598 | middle-school-social-studies-5089 | Middle School Social Studies (5089) | 1 | yes |
| 5599 | middle-school-content-knowledge-5146 | Middle School: Content Knowledge (5146) | 1 | yes |
| 5600 | praxis-special-education-core-knowledge-and-applications-5354 | Praxis Special Education: Core Knowledge and Applications (5354) | 0 | no |
| 5601 | praxis-marketing-education-5561 | Praxis Marketing Education (5561) | 1 | yes |
| 5602 | praxis-communication-and-literacy-combined-5753 | Praxis Communication and Literacy Combined (5753) | 1 | yes |
| 5603 | praxis-communication-and-literacy-writing-5724 | Praxis Communication and Literacy: Writing (5724) | 0 | no |
| 5604 | praxis-chemistry-5246 | Praxis Chemistry (5246) | 1 | yes |
| 5605 | praxis-computer-science-5652 | Praxis Computer Science (5652) | 1 | yes |
| 5606 | praxis-earth-and-space-sciences-5572 | Praxis Earth and Space Sciences (5572) | 1 | yes |
| 5607 | praxis-health-occupations-5052 | Praxis Health Occupations (5052) | 1 | yes |
| 5608 | praxis-reading-specialist-5302 | Praxis Reading Specialist (5302) | 1 | yes |
| 5609 | praxis-school-psychologist-5403 | Praxis School Psychologist (5403) | 1 | yes |
| 5610 | praxis-early-childhood-assessment-5026 | Praxis Early Childhood Assessment (5026) | 1 | yes |
| 5611 | praxis-education-of-young-children-5024 | Praxis Education of Young Children (5024) | 1 | yes |
| 5612 | praxis-early-childhood-assessment-reading-language-arts-and-social-studies-2027 | Praxis Early Childhood Assessment: Reading & Language Arts And Social Studies (2027) | 0 | no |
| 5613 | praxis-interdisciplinary-early-childhood-education-5023 | Praxis Interdisciplinary Early Childhood Education (5023) | 1 | yes |
| 5614 | praxis-citizenship-education-content-knowledge-5087 | Praxis Citizenship Education: Content Knowledge (5087) | 1 | yes |
| 5615 | principles-of-learning-and-teaching-early-childhood-5621 | Principles Of Learning And Teaching: Early Childhood (5621) | 1 | yes |
| 5616 | praxis-pre-kindergarten-education-5531 | Praxis Pre-Kindergarten Education (5531) | 1 | yes |
| 5617 | aphr-prep | aPHR Prep | 1 | yes |
| 5618 | alabama-real-estate-exam-prep | Alabama Real Estate Exam Prep | 1 | yes |
| 5619 | alaska-real-estate-exam-prep | Alaska Real Estate Exam Prep | 1 | yes |
| 5620 | arizona-real-estate-exam-prep | Arizona Real Estate Exam Prep | 1 | yes |
| 5621 | arkansas-real-estate-exam-prep | Arkansas Real Estate Exam Prep | 1 | yes |
| 5622 | california-real-estate-exam-prep | California Real Estate Exam Prep | 1 | yes |
| 5623 | alabama-real-estate-exam-prep | Alabama Real Estate Exam Prep | 1 | yes |
| 5624 | alaska-real-estate-exam-prep | Alaska Real Estate Exam Prep | 1 | yes |
| 5625 | arizona-real-estate-exam-prep | Arizona Real Estate Exam Prep | 1 | yes |
| 5626 | arkansas-real-estate-exam-prep | Arkansas Real Estate Exam Prep | 1 | yes |
| 5627 | connecticut-estate-exam-prep | Connecticut Estate Exam Prep | 1 | yes |
| 5628 | california-real-estate-exam-prep | California Real Estate Exam Prep | 1 | yes |
| 5629 | colorado-real-estate-exam-prep | Colorado Real Estate Exam Prep | 1 | yes |
| 5630 | connecticut-real-estate-exam-prep | Connecticut Real Estate Exam Prep | 1 | yes |
| 5631 | delaware-real-estate-exam-prep | Delaware Real Estate Exam Prep | 1 | yes |
| 5632 | florida-real-estate-exam-prep | Florida Real Estate Exam Prep | 1 | yes |
| 5633 | delaware-real-estate-exam-prep | Delaware Real Estate Exam Prep | 1 | yes |
| 5634 | georgia-real-estate-exam-prep | Georgia Real Estate Exam Prep | 1 | yes |
| 5635 | hawaii-real-estate-exam-prep | Hawaii Real Estate Exam Prep | 1 | yes |
| 5636 | idaho-real-estate-exam-prep | Idaho Real Estate Exam Prep | 1 | yes |
| 5637 | lowa-real-estate-exam-prep | Lowa Real Estate Exam Prep | 1 | yes |
| 5638 | phri-prep | PHRi Prep | 1 | yes |
| 5639 | kansas-real-estate-exam-prep | Kansas Real Estate Exam Prep | 1 | yes |
| 5640 | texas-all-lines-adjuster-exam-prep | Texas All-Lines Adjuster Exam Prep | 1 | yes |
| 5641 | louisiana-real-estate-exam-prep | Louisiana Real Estate Exam Prep | 1 | yes |
| 5642 | maryland-real-estate-exam-prep | Maryland Real Estate Exam Prep | 1 | yes |
| 5643 | massachuesetts-real-estate-exam-prep | Massachuesetts Real Estate Exam Prep | 1 | yes |
| 5644 | michigan-real-estate-exam-prep | Michigan Real Estate Exam Prep | 1 | yes |
| 5645 | montana-real-estate-exam-prep | Montana Real Estate Exam Prep | 1 | yes |
| 5646 | minnesota-real-estate-exam-prep | Minnesota Real Estate Exam Prep | 1 | yes |
| 5647 | missouri-real-estate-exam-prep | Missouri Real Estate Exam Prep | 1 | yes |
| 5648 | mississippi-real-estate-exam-prep | Mississippi Real Estate Exam Prep | 1 | yes |
| 5649 | nebraska-real-estate-exam-prep | Nebraska Real Estate Exam Prep | 1 | yes |
| 5650 | georgia-real-estate-exam-prep | Georgia Real Estate Exam Prep | 1 | yes |
| 5651 | hawaii-real-estate-exam-prep | Hawaii Real Estate Exam Prep | 1 | yes |
| 5652 | idaho-real-estate-exam-prep | Idaho Real Estate Exam Prep | 1 | yes |
| 5653 | illinois-real-estate-exam-prep | Illinois Real Estate Exam Prep | 1 | yes |
| 5654 | indiana-real-estate-exam-prep | Indiana Real Estate Exam Prep | 1 | yes |
| 5655 | nevada-real-estate-exam-prep | Nevada Real Estate Exam Prep | 1 | yes |
| 5656 | iowa-real-estate-exam-prep | Iowa Real Estate Exam Prep | 1 | yes |
| 5657 | kansas-real-estate-exam-prep | Kansas Real Estate Exam Prep | 1 | yes |
| 5658 | kentucky-real-estate-exam-prep | Kentucky Real Estate Exam Prep | 1 | yes |
| 5659 | new-hampshire-real-estate-exam-prep | New Hampshire Real Estate Exam Prep | 1 | yes |
| 5660 | louisiana-real-estate-exam-prep | Louisiana Real Estate Exam Prep | 1 | yes |
| 5661 | maine-real-estate-exam-prep | Maine Real Estate Exam Prep | 1 | yes |
| 5662 | maryland-real-estate-exam-prep | Maryland Real Estate Exam Prep | 1 | yes |
| 5663 | new-jersy-real-estate-exam-prep | New Jersy Real Estate Exam Prep | 1 | yes |
| 5664 | new-york-real-estate-exam-prep | New York Real Estate Exam Prep | 1 | yes |
| 5665 | north-dakota-real-estate-exam-prep | North Dakota Real Estate Exam Prep | 1 | yes |
| 5666 | ohio-real-estate-exam-prep | Ohio Real Estate Exam Prep | 1 | yes |
| 5667 | massachusetts-real-estate-exam-prep | Massachusetts Real Estate Exam Prep | 1 | yes |
| 5668 | michigan-real-estate-exam-prep | Michigan Real Estate Exam Prep | 1 | yes |
| 5669 | oklahoma-real-estate-exam-prep | Oklahoma Real Estate Exam Prep | 1 | yes |
| 5670 | pennsylvania-real-estate-exam-prep | Pennsylvania Real Estate Exam Prep | 1 | yes |
| 5671 | minnesota-real-estate-exam-prep | Minnesota Real Estate Exam Prep | 1 | yes |
| 5672 | rhode-island-real-estate-exam-prep | Rhode Island Real Estate Exam Prep | 1 | yes |
| 5673 | south-carolina-real-estate-exam-prep | South Carolina Real Estate Exam Prep | 1 | yes |
| 5674 | tennessee-real-estate-exam-prep | Tennessee Real Estate Exam Prep | 1 | yes |
| 5675 | texas-real-estate-exam-prep | Texas Real Estate Exam Prep | 1 | yes |
| 5676 | utah-real-estate-exam-prep | Utah Real Estate Exam Prep | 1 | yes |
| 5677 | vermont-real-estate-exam-prep | Vermont Real Estate Exam Prep | 1 | yes |
| 5678 | virginia-real-estate-exam-prep | Virginia Real Estate Exam Prep | 1 | yes |
| 5679 | washington-real-estate-exam-prep | Washington Real Estate Exam Prep | 1 | yes |
| 5680 | west-virginia-real-estate-exam-prep | West Virginia Real Estate Exam Prep | 1 | yes |
| 5681 | wisconsin-real-estate-exam-prep | Wisconsin Real Estate Exam Prep | 1 | yes |
| 5682 | wyoming-real-estate-exam-prep | Wyoming Real Estate Exam Prep | 1 | yes |
| 5683 | mississippi-real-estate-exam-prep | Mississippi Real Estate Exam Prep | 1 | yes |
| 5684 | missouri-real-estate-exam-prep | Missouri Real Estate Exam Prep | 1 | yes |
| 5685 | montana-real-estate-exam-prep | Montana Real Estate Exam Prep | 1 | yes |
| 5686 | nebraska-real-estate-exam-prep | Nebraska Real Estate Exam Prep | 1 | yes |
| 5687 | nevada-real-estate-exam-prep | Nevada Real Estate Exam Prep | 1 | yes |
| 5688 | new-hampshire-real-estate-exam-prep | New Hampshire Real Estate Exam Prep | 1 | yes |
| 5689 | new-jersey-real-estate-exam-prep | New Jersey Real Estate Exam Prep | 1 | yes |
| 5690 | new-york-real-estate-exam-prep | New York Real Estate Exam Prep | 1 | yes |
| 5691 | north-carolina-real-estate-exam-prep | North Carolina Real Estate Exam Prep | 1 | yes |
| 5692 | north-dakota-real-estate-exam-prep | North Dakota Real Estate Exam Prep | 1 | yes |
| 5693 | ohio-real-estate-exam-prep | Ohio Real Estate Exam Prep | 1 | yes |
| 5694 | oklahoma-real-estate-exam-prep | Oklahoma Real Estate Exam Prep | 1 | yes |
| 5695 | oregon-real-estate-exam-prep | Oregon Real Estate Exam Prep | 1 | yes |
| 5696 | pennsylvania-real-estate-exam-prep | Pennsylvania Real Estate Exam Prep | 1 | yes |
| 5697 | rhode-island-real-estate-exam-prep | Rhode Island Real Estate Exam Prep | 1 | yes |
| 5698 | south-carolina-real-estate-exam-prep | South Carolina Real Estate Exam Prep | 1 | yes |
| 5699 | south-dakota-real-estate-exam-prep | South Dakota Real Estate Exam Prep | 1 | yes |
| 5700 | tennessee-real-estate-exam-prep | Tennessee Real Estate Exam Prep | 1 | yes |
| 5701 | texas-real-estate-exam-prep | Texas Real Estate Exam Prep | 1 | yes |
| 5702 | utah-real-estate-exam-prep | Utah Real Estate Exam Prep | 1 | yes |
| 5703 | vermont-real-estate-exam-prep | Vermont Real Estate Exam Prep | 1 | yes |
| 5704 | virginia-real-estate-exam-prep | Virginia Real Estate Exam Prep | 1 | yes |
| 5705 | washington-real-estate-exam-prep | Washington Real Estate Exam Prep | 1 | yes |
| 5706 | west-virginia-real-estate-exam-prep | West Virginia Real Estate Exam Prep | 1 | yes |
| 5707 | wisconsin-real-estate-exam-prep | Wisconsin Real Estate Exam Prep | 1 | yes |
| 5708 | wyoming-real-estate-exam-prep | Wyoming Real Estate Exam Prep | 1 | yes |
| 5709 | teaching-students-with-visual-impairments-5282 | Teaching Students with Visual Impairments (5282) | 1 | yes |
| 5710 | english-language-arts-content-knowledge-5038 | English Language Arts: Content Knowledge (5038) | 1 | yes |
| 5711 | family-and-consumer-sciences-5123 | Family and Consumer Sciences (5123) | 1 | yes |
| 5712 | physical-education-content-and-design-5095 | Physical Education: Content and Design (5095) | 1 | yes |
| 5713 | special-education-core-knowledge-and-applications-5354 | Special Education: Core Knowledge and Applications (5354) | 0 | no |
| 5714 | english-language-arts-content-analysis-5039 | English Language Arts: Content & Analysis (5039) | 1 | yes |
| 5715 | speech-communication-content-knowledge-5221 | Speech Communication: Content Knowledge (5221) | 1 | yes |
| 5716 | world-and-us-history-content-knowledge-5941 | World and US History: Content Knowledge (5941) | 1 | yes |
| 5717 | english-language-arts-and-social-studies-5154 | English Language Arts and Social Studies (5154) | 1 | yes |
| 5718 | social-studies-content-and-interpretation-5086 | Social Studies: Content and Interpretation (5086) | 1 | yes |
| 5719 | sociology-5952 | Sociology (5952) | 0 | no |
| 5720 | speech-and-theatre-5222 | Speech and Theatre (5222) | 1 | yes |
| 5721 | theatre-5641 | Theatre (5641) | 1 | yes |
| 5722 | technology-education-5051 | Technology Education (5051) | 1 | yes |
| 5723 | praxis-physical-science-5485 | Praxis Physical Science (5485) | 1 | yes |
| 5724 | praxis-teaching-reading-k-12-5206 | Praxis Teaching Reading: K-12 (5206) | 1 | yes |
| 5725 | special-education-teaching-students-with-behavioral-disorders-and-emotional-disturbances-5372 | Special Education: Teaching Students with Behavioral Disorders and Emotional Disturbances (5372) | 1 | yes |
| 5726 | florida-real-estates-exam-prep | Florida Real Estate Exam Prep | 1 | yes |
| 5727 | praxis-special-education-teaching-students-with-learning-disabilities-5383 | Praxis  Special Education: Teaching Students with Learning Disabilities (5383) | 1 | yes |
| 5728 | praxis-special-education-education-of-deaf-and-hard-of-hearing-students-5272 | Praxis Special Education: Education of Deaf and Hard of Hearing Students (5272) | 1 | yes |
| 5729 | praxis-special-education-core-knowledge-and-mild-to-moderate-applications-5543 | Praxis Special Education: Core Knowledge and Mild to Moderate Applications (5543) | 1 | yes |
| 5730 | praxis-core-knowledge-and-severe-to-profound-applications-5545 | Praxis Core Knowledge and Severe to Profound Applications (5545) | 1 | yes |
| 5731 | maine-real-estate-exams-prep | Maine Real Estate Exams Prep | 1 | yes |
| 5732 | praxis-special-education-severe-to-profound-5547 | Praxis Special Education: Severe to Profound (5547) | 1 | yes |
| 5733 | kentucky-real-estate-exams-prep | Kentucky Real Estate Exams Prep | 1 | yes |
| 5734 | praxis-psychology-5391 | Praxis Psychology (5391) | 0 | no |
| 5735 | praxis-journalism-5224 | Praxis Journalism (5224) | 0 | no |
| 5736 | praxis-pennsylvania-grades-4-8-subject-concentration-5156 | Praxis Pennsylvania Grades 4-8 Subject Concentration (5156) | 1 | yes |
| 5737 | praxis-special-education-teaching-speech-to-students-with-language-impairments-5881 | Praxis Special Education: Teaching Speech to Students with Language Impairments (5881) | 1 | yes |
| 5738 | early-childhood-assessment-mathematics-science-5028 | Early Childhood Assessment: Mathematics & Science (5028) | 0 | no |
| 5739 | national-real-estate-salesperson-exam-prep | National Real Estate Salesperson Exam Prep | 1 | yes |
| 5740 | social-studies-content-knowledge-5081 | Social Studies: Content Knowledge (5081) | 0 | no |
| 5741 | physics-5266 | Physics (5266) | 1 | yes |
| 5742 | technology-and-engineering-education-5053 | Technology and Engineering Education (5053) | 1 | yes |
| 5743 | stem-for-the-elementary-grades-5036 | STEM for the Elementary Grades (5036) | 1 | yes |
| 5744 | elementary-education-math-specialist-5037 | Elementary Education: Math Specialist (5037) | 1 | yes |
| 5745 | national-real-estate-broker-exam-prep | National Real Estate Broker Exam Prep | 1 | yes |
| 5746 | english-to-speakers-of-other-languages-5362 | English to Speakers of Other Languages (5362) | 1 | yes |
| 5747 | praxis-pennsylvania-grades-4-8-math-and-science-5155 | Praxis Pennsylvania Grades 4-8: Math and Science (5155) | 1 | yes |
| 5748 | gre-2 | GRE | 0 | no |
| 5749 | gre | GRE | 1 | yes |
| 5750 | praxis-elementary-education-multiple-subjects-8000 | Praxis Elementary Education: Multiple Subjects (8000) | 1 | yes |
| 5751 | gace-721-history-6-12-study-guide | GACE 721 History (6–12) Study Guide | 1 | yes |
| 5752 | toefl-prep | Toefl Prep | 1 | yes |
| 5753 | safe-mlo-prep | Safe Mlo Prep | 1 | yes |
| 5754 | aepa-early-childhood-education-az036-prep | AEPA Early Childhood Education AZ036 Prep | 1 | yes |
| 5755 | aepa-field-93-professional-knowledge-early-childhood | AEPA FIELD 93: Professional Knowledge—Early Childhood | 1 | yes |
| 5756 | gace-709-agriculture-6-12-study-guide | GACE 709 Agriculture (6–12) Study Guide | 1 | yes |
| 5757 | gace-743-latin-p-12-study-guide | GACE 743 Latin (P–12) Study Guide | 1 | yes |
| 5758 | gace-716-marketing-6-12-study-guide | GACE 716 Marketing (6–12) Study Guide | 1 | yes |
| 5759 | gace-726-art-p-12-study-guide | GACE 726 Art (P–12) Study Guide | 1 | yes |
| 5760 | gace-348-literacy-specialist-study-guide | GACE 348 Literacy Specialist Study Guide | 1 | yes |
| 5761 | gace-706-middle-grades-language-arts-4-8-study-guide | GACE 706 Middle Grades Language Arts (4–8) Study Guide | 1 | yes |
| 5762 | gace-705-middle-grades-science-4-8-study-guide | GACE 705 Middle Grades Science (4–8) Study Guide | 1 | yes |
| 5763 | gace-707-middle-grades-social-science-4-8-study-guide | GACE 707 Middle Grades Social Science (4–8) Study Guide | 1 | yes |
| 5764 | gace-719-economics-6-12-study-guide | GACE 719 Economics (6–12) Study Guide | 1 | yes |
| 5765 | texes-art-ec-12-178 | TExES Art EC-12 (178) | 1 | yes |
| 5766 | texes-agriculture-food-and-natural-resources-6-12-272 | TExES Agriculture, Food, and Natural Resources 6-12 (272) | 1 | yes |
| 5767 | texes-american-sign-language-184 | TExES American Sign Language (184) | 1 | yes |
| 5768 | texes-business-and-finance-6-12-276 | TExES Business and Finance 6-12 (276) | 1 | yes |
| 5769 | texes-educational-diagnostician-253 | TEXES Educational Diagnostician (253) | 1 | yes |
| 5770 | texes-dance-6-12-279 | TExES Dance 6-12 (279) | 1 | yes |
| 5771 | texes-theatre-ec-12-180 | TExES Theatre EC-12 (180) | 1 | yes |
| 5772 | texes-speech-7-12-129 | TExES Speech 7-12 (129) | 1 | yes |
| 5773 | texes-technology-education-6-12-171 | TExES Technology Education 6-12 (171) | 1 | yes |
| 5774 | texes-special-education-supplemental-163 | TExES SPECIAL EDUCATION SUPPLEMENTAL (163) | 1 | yes |
| 5775 | texes-special-education-ec-12-161 | TExES SPECIAL EDUCATION EC-12 (161) | 1 | yes |
| 5776 | texes-social-studies-4-8-118 | TExES Social  Studies 4-8 (118) | 1 | yes |
| 5777 | texes-superintendent-195 | TExES SUPERINTENDENT (195) | 1 | yes |
| 5778 | texes-school-librarian-150 | TExES School Librarian (150) | 1 | yes |
| 5779 | texes-science-4-8-116 | TExES Science 4-8 (116) | 1 | yes |
| 5780 | texes-social-studies-7-12-232 | TExES Social Studies 7-12 (232) | 1 | yes |
| 5781 | texes-physical-science-6-12-237 | TExES Physical Science 6-12 (237) | 1 | yes |
| 5782 | texes-physical-education-ec-12-258 | TExES Physical Education EC-12 (258) | 1 | yes |
| 5783 | texes-school-counselor-252 | TExES School Counselor (252) | 1 | yes |
| 5784 | texes-principal-as-instructional-leader-268 | TExES Principal as Instructional Leader (268) | 1 | yes |
| 5785 | texes-english-language-arts-and-reading-4-8-217 | TExES English Language Arts and Reading 4-8 (217) | 1 | yes |
| 5786 | texes-english-as-a-second-language-supplemental-154 | TExES English as a Second Language Supplemental (154) | 1 | yes |
| 5787 | texes-health-science-6-12-273 | TExES Health Science 6-12 (273) | 1 | yes |
| 5788 | texes-core-subjects-211 | TExES Core Subjects (211) | 1 | yes |
| 5789 | foundations-of-reading-890 | Foundations of Reading (890) | 1 | yes |
| 5790 | gace-718-physics-6-12-study-guide | GACE 718 Physics (6–12) Study Guide | 1 | yes |
| 5791 | gace-738-political-science-6-12-study-guide | GACE 738 Political Science (6–12) Study Guide | 1 | yes |
| 5792 | gace-723-music-p-12-study-guide | GACE 723 Music (P–12) Study Guide | 1 | yes |
| 5793 | gace-722-school-counseling-study-guide | GACE 722 School Counseling Study Guide | 1 | yes |
| 5794 | gace-728-school-librarian-study-guide | GACE 728 School Librarian Study Guide | 1 | yes |
| 5795 | gace-724-school-psychology-study-guide | GACE 724 School Psychology Study Guide | 1 | yes |
| 5796 | texes-pedagogy-and-professional-responsibilities-for-trade-and-industrial-education-6-12-370 | TExES Pedagogy and Professional Responsibilities for Trade and Industrial Education 6-12 (370) | 1 | yes |
| 5797 | gace-717-science-6-12-study-guide | GACE 717 Science (6–12) Study Guide | 1 | yes |
| 5798 | gace-732-special-education-academic-content-concentrations-p-8-study-guide | GACE 732 Special Education Academic Content Concentrations (P–8) Study Guide | 0 | no |
| 5799 | gace-744-special-education-academic-content-concentrations-p-8-study-guide | GACE 744 Special Education Academic Content Concentrations  (P–8) Study Guide | 1 | yes |
| 5800 | sat-prep | SAT Prep | 1 | yes |
| 5801 | gace-731-special-education-adapted-curriculum-p-12-study-guide | GACE 731 Special Education Adapted Curriculum (P–12) Study Guide | 1 | yes |
| 5802 | gace-734-special-education-deaf-education-p-12-study-guide | GACE 734 Special Education Deaf Education (P-12) Study Guide | 1 | yes |
| 5803 | gace-735-special-education-general-curriculum-p-12-study-guide | GACE 735 Special Education General Curriculum (P–12) Study Guide | 1 | yes |
| 5804 | gace-703-special-education-general-curriculum-elementary-education-p-5-study-guide | GACE 703 Special Education General Curriculum—Elementary Education (P–5) Study Guide | 1 | yes |
| 5805 | gace-406-application-of-literacy-instruction-for-deaf-education-study-guide | GACE 406 Application of Literacy Instruction for Deaf Education Study Guide | 1 | yes |
| 5806 | gace-418-application-of-the-science-of-reading-study-guide | GACE 418 Application of the Science of Reading Study Guide | 1 | yes |
| 5807 | gace-350-fundamentals-of-the-science-of-reading-study-guide | GACE 350 Fundamentals of the Science of Reading Study Guide | 1 | yes |
| 5808 | gace-334-educational-leadership-tier-i-study-guide | GACE 334 Educational Leadership—Tier I Study Guide | 1 | yes |
| 5809 | texes-pedagogy-and-professional-responsibilities-ec-12-160 | TExES Pedagogy and Professional Responsibilities EC-12 (160) | 1 | yes |
| 5810 | gace-349-paraprofessional-study-guide | GACE 349 Paraprofessional Study Guide | 1 | yes |
| 5811 | texes-music-ec-12-177 | TExES Music EC–12 (177) | 1 | yes |
| 5812 | gace-736-behavioral-science-6-12-study-guide | GACE 736 Behavioral Science (6–12) Study Guide | 1 | yes |
| 5813 | gace-710-biology-6-12-study-guide | GACE 710 Biology (6–12) Study Guide | 1 | yes |
| 5814 | gace-701-birth-through-kindergarten-b-k-study-guide | GACE 701 Birth Through Kindergarten (B–K) Study Guide | 1 | yes |
| 5815 | gace-715-business-6-12-study-guide | GACE 715 Business (6–12) Study Guide | 1 | yes |
| 5816 | gace-712-chemistry-6-12-study-guide | GACE 712 Chemistry (6–12) Study Guide | 1 | yes |
| 5817 | gace-725-computer-science-p-12-study-guide | GACE 725 Computer Science (P–12) Study Guide | 1 | yes |
| 5818 | gace-702-elementary-education-p-5-study-guide | GACE 702 Elementary Education (P–5) Study Guide | 1 | yes |
| 5819 | gace-739-engineering-and-technology-p-12-study-guide | GACE 739 Engineering and Technology (P–12) Study Guide | 1 | yes |
| 5820 | gace-713-english-6-12-study-guide | GACE 713 English (6–12) Study Guide | 1 | yes |
| 5821 | gace-714-family-and-consumer-sciences-6-12-study-guide | GACE 714 Family and Consumer Sciences (6–12) Study Guide | 1 | yes |
| 5822 | gace-727-english-to-speakers-of-other-languages-p-12-study-guide | GACE 727 English to Speakers of Other Languages (P–12) Study Guide | 1 | yes |
| 5823 | gace-720-geography-6-12-study-guide | GACE 720 Geography (6–12) Study Guide | 1 | yes |
| 5824 | texes-chemistry-7-12-240 | TExES Chemistry 7-12 (240) | 1 | yes |
| 5825 | gace-729-health-p-12-study-guide | GACE 729 Health (P–12) Study Guide | 1 | yes |
| 5826 | gace-737-health-and-physical-education-p-12-study-guide | GACE 737 Health and Physical Education (P–12) Study Guide | 1 | yes |
| 5827 | texes-computer-science-8-12-241-study-guide | TExES Computer Science 8-12 (241) Study Guide | 1 | yes |
| 5828 | texes-gifted-and-talented-supplemental-162 | TExES Gifted and Talented Supplemental (162) | 1 | yes |
| 5829 | texes-history-7-12-233 | TExES History 7-12 (233) | 1 | yes |
| 5830 | texes-health-ec-12-257 | TExES Health EC-12 (257) | 1 | yes |
| 5831 | texes-journalism-7-12-256 | TExES Journalism 7-12 (256) | 1 | yes |
| 5832 | texes-languages-other-than-english-lote-spanish-613 | TExES Languages Other Than English (LOTE) Spanish (613) | 1 | yes |
| 5833 | texes-science-7-12-236 | TExES Science 7-12 (236) | 1 | yes |
| 5834 | texes-core-subjects-ec-6-391 | TExES Core Subjects EC-6 (391) | 1 | yes |
| 5835 | foundations-of-reading-190 | Foundations of Reading (190) | 0 | no |
| 5836 | texes-life-science-7-12-238 | TExES Life Science 7-12 (238) | 1 | yes |
| 5837 | texes-english-language-arts-and-reading-7-12-331 | TExES English Language Arts and Reading 7-12 (331) | 1 | yes |
| 5838 | texes-science-of-teaching-reading-293 | TExES Science of Teaching Reading (293) | 1 | yes |
| 5839 | texes-bilingual-education-supplemental-164 | TExES Bilingual Education Supplemental (164) | 1 | yes |
| 5840 | texes-special-education-specialist-ec-12-186 | TExES Special Education Specialist EC-12 (186) | 0 | no |
| 5841 | gace-711-mathematics-6-12 | GACE 711 Mathematics (6–12) | 1 | yes |
| 5842 | texes-mathematics-4-8-115 | TExES Mathematics 4-8 (115) | 1 | yes |
| 5843 | texes-mathematics-science-4-8-114 | TExES Mathematics/Science 4–8 (114) | 1 | yes |
| 5844 | texes-mathematics-7-12-235 | TExES Mathematics 7-12 (235) | 1 | yes |
| 5845 | gace-middle-grades-math-4-8-704 | GACE Middle Grades Math (4-8) (704) | 1 | yes |
| 5846 | praxis-art-content-knowledge-5134 | Praxis Art: Content Knowledge (5134) | 0 | no |
| 5847 | praxis-government-political-science-5931 | Praxis Government/Political Science (5931) | 0 | no |
| 5848 | praxis-early-childhood-education-foundational-knowledge-and-content-5534 | Praxis Early Childhood Education: Foundational Knowledge and Content (5534) | 0 | no |
| 5849 | comptia-ai-sec | ComPTIA AI SEC | 0 | no |
| 5850 | test-mac-studio | Test Mac Studio | 0 | no |

## Appendix B — local user schema query evidence

Read-only `SHOW COLUMNS FROM users` result (column names/types/nullability/key/extra only, no user records or column values). A dash denotes empty key/extra metadata. No UUID column was returned. Original source schema: `database/migrations/2014_10_12_000000_create_users_table.php:16`; current local database metadata is recorded below rather than inferred from that initial migration.

| Column | SQL type | Nullable | Key | Extra |
|---|---|---|---|---|
| id | bigint unsigned | NO | PRI | auto_increment |
| website_id | bigint unsigned | NO | MUL | - |
| name | varchar(255) | NO | - | - |
| email | varchar(255) | YES | - | - |
| username | varchar(64) | NO | UNI | - |
| rocket_chat_username | varchar(64) | YES | UNI | - |
| referral_code | varchar(255) | YES | - | - |
| referred_by_id | bigint unsigned | YES | MUL | - |
| gender | enum('male','female','rather_not_say','others') | YES | - | - |
| phone | varchar(255) | YES | - | - |
| email_verified_at | timestamp | YES | - | - |
| email_notified | tinyint(1) | NO | - | - |
| rocket_chat_notified | tinyint(1) | NO | - | - |
| phone_verified_at | timestamp | YES | - | - |
| password | varchar(255) | NO | - | - |
| temporary_password_change_recommended | tinyint(1) | NO | - | - |
| temporary_password_created_at | timestamp | YES | - | - |
| role | enum('client','tutor','admin') | NO | - | - |
| permission_id | int | YES | - | - |
| address | varchar(255) | YES | - | - |
| is_superadmin | int | YES | - | - |
| last_seen | datetime | YES | - | - |
| avatar | longtext | YES | - | - |
| deactivation_reason | longtext | YES | - | - |
| deactivated_at | datetime | YES | - | - |
| deactivated_by | int | YES | - | - |
| status | int | NO | - | - |
| receive_marketing_emails | tinyint(1) | NO | - | - |
| remember_token | varchar(100) | YES | - | - |
| created_at | timestamp | YES | - | - |
| updated_at | timestamp | YES | - | - |
| last_active | datetime | YES | - | - |
| total_points | int unsigned | NO | - | - |
| signup_ip | varchar(45) | YES | - | - |
| signup_country_code | varchar(10) | YES | - | - |
| signup_country | varchar(255) | YES | - | - |
| signup_referrer_source | varchar(100) | YES | - | - |
| signup_referrer_host | varchar(255) | YES | - | - |
| signup_referrer_url | text | YES | - | - |
| signup_os | varchar(100) | YES | - | - |
| signup_device | varchar(50) | YES | - | - |
| signup_browser | varchar(100) | YES | - | - |
| signup_user_agent | text | YES | - | - |
| signup_landing_url | text | YES | - | - |
| signup_query | text | YES | - | - |
| signup_utm_source | varchar(255) | YES | - | - |
| signup_utm_medium | varchar(255) | YES | - | - |
| signup_utm_campaign | varchar(255) | YES | - | - |
| signup_utm_term | varchar(255) | YES | - | - |
| signup_utm_content | varchar(255) | YES | - | - |
| community_forum_revoked_at | timestamp | YES | - | - |
| community_forum_revoked_by | bigint unsigned | YES | MUL | - |
| community_forum_revoke_reason | text | YES | - | - |
| discourse_user_id | bigint unsigned | YES | UNI | - |
| discourse_username | varchar(100) | YES | - | - |
| community_forum_last_synced_at | timestamp | YES | - | - |
| community_forum_last_sync_error | text | YES | - | - |
| can_manage_all_course_content | tinyint(1) | NO | - | - |
| tutor_payout_preferences | text | YES | - | - |
| google_sub | varchar(255) | YES | - | - |
| normalized_email | varchar(255) | YES | - | VIRTUAL GENERATED |
| video_session_calendar_token | text | YES | - | - |
| video_session_calendar_token_hash | varchar(64) | YES | UNI | - |

## Gaps & risks

- **Eligibility mismatch:** historic paid membership survives subscription expiry; current learning entitlement does not. Choose and name the new app's policy before exporting course IDs. (`app/Repositories/CommunityForumRepo.php:306`, `app/Support/SubjectAccessResolver.php:44`.)
- **Refund/reversal lifecycle UNKNOWN:** no confirmed course-refund ingestion/revocation; the numeric payment map has no refund state. Deleting payment evidence does not itself revoke learning entitlements in the admin handler. (`app/Repositories/StatusRepository.php:84`, `app/Http/Controllers/Admin/Planpayments/PlanPaymentsController.php:213`.)
- **Identity/authorization:** website-scoped emails, inactive-client login, API role-check bypass and the superadmin spelling mismatch need explicit treatment. Avoid exporting the whole User model. (`app/Services/UserService.php:24`, `app/Http/Controllers/Auth/LoginController.php:56`, `app/Repositories/RoleRepository.php:43`, `app/Models/User.php:254`, `routes/api.php:23`.)
- **Course granularity:** shared slugs and subject-only/custom entitlements make “one course ID = full course access” unsafe. (`app/Models/Core/Course.php:64`, `app/Models/Core/Plan.php:63`, `app/Services/PaidSubscriptionActivationService.php:272`.)
- **Delivery completeness:** model observers alone do not cover bulk query updates; existing expiry/item code uses them. Add durable outbox/reconciliation and decide how account/course/subscription changes invalidate external access. (`app/Jobs/ExpireSubscriptionPlans.php:51`, `app/Models/Core/Subscription.php:51`, `app/Models/Concerns/ChecksAssignmentAccess.php:17`.)
- **Deployment state UNKNOWN:** runtime versions, production catalog parity, enabled integration settings, worker/scheduler health, deployed Discourse plugin and external API consumers were not verified. The report records local code/configuration and local read-only data, not production assurance. (`composer.lock:2461`, `config/discourse.php:4`, `app/Repositories/CommunityForumRepo.php:86`, `app/Console/Kernel.php:51`; `prepsaret-inventory.md:146`.)
