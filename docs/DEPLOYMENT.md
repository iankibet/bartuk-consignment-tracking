# Deploying Bartuk Consignment Tracking

A standard Laravel 13 + Vue (Vite) app. The same steps apply to the UAT and
production servers.

## Server requirements

- PHP **8.4** with `bcmath, ctype, curl, dom, fileinfo, mbstring, openssl, pdo_mysql (or pdo_pgsql), tokenizer, xml, zip`
- Composer 2, Node 20+ (only to build the front end; it can be built in CI instead)
- MySQL 8 / MariaDB 10.6+ / PostgreSQL 14+ (SQLite is fine for a small UAT)
- A web server (Nginx or Apache) pointing at `public/`, over HTTPS
- An SMTP account (or Mailgun / SES / Postmark) for the request, alert and daily report emails
- Cron and a process manager (Supervisor or systemd) for the queue worker

## First install

```bash
git clone git@github.com:iankibet/bartuk-consignment-tracking.git
cd bartuk-consignment-tracking
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env
php artisan key:generate
```

Edit `.env` (see below), then:

```bash
php artisan migrate --force
php artisan sh:add-admin          # the first administrator; asks for name, email, phone, password
php artisan storage:link
php artisan optimize
```

**Do not run `db:seed` on UAT or production.** The seeder loads demo data
(example clients, BLs and `@example.test` logins with the password "password").

The fixed-date Kenyan public holidays come with the migrations. Admins add the
moveable ones (Easter, Idd) each year at Settings › Core › Public holidays.

## `.env` settings

| Key | Value |
|---|---|
| `APP_NAME` | `"Bartuk Consignment Tracking"` |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `APP_URL` | the public HTTPS address (used in email links) |
| `APP_TIMEZONE` | `Africa/Nairobi` (the charge clock and report times rely on it) |
| `DB_*` | the database connection |
| `QUEUE_CONNECTION` | `database` (default) or `redis` |
| `MAIL_MAILER` | `smtp` (or `mailgun`, `ses`, `postmark`); the default `log` sends nothing |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME` | from the mail provider |
| `MAIL_FROM_ADDRESS` / `MAIL_FROM_NAME` | e.g. `ops@bartuk.co.ke` / `"Bartuk Logistics"` |
| `DOCUMENTS_DISK` | `local` (default, private, under `storage/app/private`) or an `s3` disk for BL documents |
| `SESSION_SECURE_COOKIE` | `true` behind HTTPS |

Documents are private: downloads go through short-lived signed links, never
a public URL. If you use the `local` disk, back up `storage/app/private`
along with the database.

## Scheduler (cron)

The storage charge alerts (07:00) and the daily BL reports (at the time set in
Settings › Core › Daily report) run from Laravel's scheduler:

```bash
* * * * * cd /var/www/bartuk-consignment-tracking && php artisan schedule:run >> /dev/null 2>&1
```

Check it with `php artisan schedule:list`.

## Queue worker

Notifications (welcome emails, document requests, charge alerts, in-app
bell) are queued; the daily reports are sent straight from the scheduler. Keep
a worker running, for example with Supervisor:

```ini
[program:bartuk-queue]
command=php /var/www/bartuk-consignment-tracking/artisan queue:work --sleep=3 --tries=3 --max-time=3600
user=www-data
autostart=true
autorestart=true
stopwaitsecs=3600
stdout_logfile=/var/www/bartuk-consignment-tracking/storage/logs/queue.log
```

## Updating

```bash
php artisan down
git pull origin main
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
php artisan queue:restart
php artisan up
```

## Checks after deploying

1. Sign in as the admin; the Dashboard loads.
2. Open a BL, switch its daily report on and press **Send now**: the email
   arrives (this proves the mail settings). Create a user: the welcome email
   arrives (this proves the queue worker too).
3. `php artisan schedule:list` shows `cts:charge-alerts` and `cts:daily-reports`.
4. Upload a document on a BL and download it again (this proves the documents disk).

## Handy commands

| Command | What it does |
|---|---|
| `php artisan sh:add-admin` | Create another administrator |
| `php artisan cts:daily-reports --bl=MEDUKE5390044 --force` | Send one BL's report now, even if it is switched off |
| `php artisan cts:charge-alerts` | Send the storage charge warnings now |
| `php artisan queue:failed` / `queue:retry all` | Inspect or retry failed emails |
