# Bartuk production

GitHub Actions deploys `main` to `https://bartuk.sm.ke` using the AI Tasks server.
Each build uploads a timestamped release with Composer dependencies and Vite assets.
Releases share `shared/.env`, `shared/database.sqlite` and `shared/storage`.
The deploy script migrates and warms the release before switching `current`.

## First deployment

1. Authorize the dedicated Actions public key in the `sdp` account on the production
   server. In GitHub's `production` environment, configure the `DEPLOY_HOST` variable
   as the `sdp` SSH destination and set the `DEPLOY_SSH_KEY` secret.
2. As root, create the site directory and install the Caddy site using the server's
   existing site import convention. The PHP-FPM pool must have read access to the
   environment and write access to shared storage and SQLite. These files are
   owned by `sdp`. The `bartuk.sm.ke` DNS record must point to the production origin.
3. Run **Deploy production** from `main`. Its first release creates the shared
   environment and database. Verify `https://bartuk.sm.ke/up` succeeds.
4. Install `worker.conf` under `/etc/supervisor/conf.d/bartuk.conf`, run
   `supervisorctl reread` and `supervisorctl update`, and install `scheduler.cron` as
   `/etc/cron.d/bartuk` with root ownership and mode 0644. The worker runs as `sdp`
   and restarts after deployments. Cron resolves `current` each minute.
5. From `current`, run `php8.5 artisan sh:add-admin` as `sdp` to create the first
   administrator. Configure production mail in `shared/.env` and redeploy before
   enabling daily email reports. Set the GitHub environment variables
   `VITE_GOOGLE_CLIENT_ID` and `VITE_RECAPTCHA_KEY` if enabling those integrations.
