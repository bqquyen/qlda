# Phase 7 local production deployment

The deployment runs Next.js with a production build and Laravel on PHP-FPM. Nginx publishes a single loopback origin at **http://localhost:8077**. It sends `/api`, `/sanctum/csrf-cookie`, and `/up` to Laravel and all other paths to Next.js. The browser uses relative API URLs. MySQL 8.0 lives on a private network and persists application data, cache and sessions in a Phase 7 volume. Queues run synchronously and mail goes to the application log. The separate Compose project uses production configuration and disables Laravel debug output.

## Requirements and first startup

Use Docker Engine or Docker Desktop with the Compose v2 plugin, Docker daemon access, Bash, OpenSSL, and an internet connection to fetch images and locked dependencies. Run from the repository root. Port 8077 must be available.

```bash
# Once per checkout. The subshell refuses to overwrite an existing file.
(
  umask 077
  set -o noclobber
  {
    printf 'DEPLOY_APP_KEY=base64:%s\n' "$(openssl rand -base64 32)"
    for key in DEPLOY_DB_PASSWORD DEPLOY_DB_ROOT_PASSWORD DEPLOY_DEMO_PASSWORD; do
      printf '%s=%s\n' "$key" "$(openssl rand -hex 24)"
    done
  } > deploy/.env
)
deploy/compose build backend frontend seed
deploy/compose up -d --wait mysql
deploy/compose run --rm --no-deps backend php artisan migrate --force
deploy/compose run --rm seed
deploy/compose up -d --wait
deploy/compose ps
curl --fail http://localhost:8077/up
```

The optional settings and their defaults are in `deploy/.env.example`. Keep `DEPLOY_APP_KEY` across restarts and restores. MySQL uses its initialization passwords when the data volume is first created. To change the local port, set `DEPLOY_PORT`, `DEPLOY_AUTHORITY` (`localhost:PORT`) and `DEPLOY_ORIGIN` (`http://localhost:PORT`) together. Use `localhost` in the browser so the host matches the proxy and the cookie scope. Compose gives shell environment variables precedence over values in `deploy/.env`.

For subsequent starts, run `deploy/compose up -d --wait`. Use `deploy/compose logs --tail=100` to inspect all services and `deploy/compose stop` to stop them. `deploy/compose down` removes containers and networks and retains the database volume.

For schema updates, stop the proxy, take a backup, rebuild the images, and run the migration command above before bringing the proxy back. Inspect applied migrations with `deploy/compose exec backend php artisan migrate:status`.

## Synthetic demo accounts

The explicit seed command loads the approved Phase 6 dataset and substitutes the generated `DEPLOY_DEMO_PASSWORD` for the fixture passwords before committing. Initialization requires a freshly migrated Phase 7 database with an empty users table. All of these accounts use the value in your ignored `deploy/.env`; share it privately with intended participants.

| Account | Role |
| --- | --- |
| `admin@achoen.com` | Admin |
| `manager@achoen.com` | Manager |
| `employee@achoen.com` | Employee |
| `peer@achoen.com` | Second Employee for shift exchange |

The seed creates a paid historical payroll, a schedule for the current day in Vietnam business time, and pending leave and shift exchange requests. Attendance buttons depend on the actual shift window. To initialize a fresh demo, stop the project with `deploy/compose down`, set `DEPLOY_DATA_SLOT` in `deploy/.env` to a new value such as `demo-02`, and repeat the startup commands from MySQL startup onward. The previous volume remains available by selecting its slot again.

## Backup and restore

Keep SQL dumps and a private copy of `deploy/.env` outside the repository. Treat dumps as confidential because they include password hashes and application data. Stop the proxy to pause browser writes. The following commands use the database credentials already present inside the MySQL container.

```bash
backup_file=~/qlda-phase7-demo.sql
deploy/compose stop proxy
(umask 077; set -o noclobber; deploy/compose exec -T mysql sh -ec '
  MYSQL_PWD="$MYSQL_PASSWORD" mysqldump -u "$MYSQL_USER" \
    --single-transaction --no-tablespaces --set-gtid-purged=OFF \
    --ignore-table="$MYSQL_DATABASE.sessions" "$MYSQL_DATABASE"
  MYSQL_PWD="$MYSQL_PASSWORD" mysqldump -u "$MYSQL_USER" \
    --no-data --no-tablespaces --set-gtid-purged=OFF "$MYSQL_DATABASE" sessions
' > "$backup_file")
deploy/compose up -d --wait
```

The dump includes the sessions table definition and omits active session rows. To restore, run `deploy/compose down`, select a **new** `DEPLOY_DATA_SLOT` in `deploy/.env`, then run the following. Keep the original slot available until you have verified the restore. Users will sign in again.

```bash
backup_file=~/qlda-phase7-demo.sql
deploy/compose up -d --wait mysql
deploy/compose exec -T mysql sh -ec '
  MYSQL_PWD="$MYSQL_PASSWORD" mysql -u "$MYSQL_USER" "$MYSQL_DATABASE"
' < "$backup_file"
deploy/compose run --rm --no-deps backend php artisan migrate --force
deploy/compose up -d --wait
```

## Optional public HTTPS demo

Start this only after project-owner approval and confirm the selected database contains synthetic data exclusively. Install the host-native `cloudflared` release for your operating system and CPU from Cloudflare. A Quick Tunnel works without an account, purchased domain, or subscription. [Official downloads](https://developers.cloudflare.com/tunnel/downloads/) · [Quick Tunnel instructions](https://developers.cloudflare.com/tunnel/get-started/quick-tunnels/)

1. Verify the app locally. Start `cloudflared tunnel --url http://127.0.0.1:8077` in a dedicated terminal, using the configured loopback port. For a demo limited to invited participants, use Cloudflare's `--allowed-mail` flag and require each visitor to verify their email.
2. Copy the hostname printed by `cloudflared` and set the following in `deploy/.env`. Until the proxy accepts that hostname, it returns 404 for the tunnel URL.

   ```dotenv
   DEPLOY_HOST=<generated-host>.trycloudflare.com
   DEPLOY_AUTHORITY=<generated-host>.trycloudflare.com
   DEPLOY_ORIGIN=https://<generated-host>.trycloudflare.com
   DEPLOY_SCHEME=https
   DEPLOY_SECURE_COOKIE=true
   ```

3. Run `deploy/compose up -d --wait`. From a fresh browser profile, open the actual HTTPS URL. Verify login and logout for all three roles and inspect the browser's cookies. The session cookie should be host-only, Secure, HttpOnly and SameSite=Lax. The Secure XSRF cookie remains readable by Axios for CSRF protection.
4. Press Ctrl+C in the tunnel terminal to end public access. Restore the local values from `deploy/.env.example` and run `deploy/compose up -d --wait` to resume local HTTP.

The generated URL changes on each tunnel start. Keep the laptop online and awake while sharing it. Quick Tunnels have no uptime guarantee, cap concurrent in-flight requests at 200, and lack server-sent event support. Anyone with an unrestricted URL can reach the login page. Service ports for MySQL and PHP-FPM are private. [Quick Tunnel limitations](https://developers.cloudflare.com/tunnel/get-started/quick-tunnels/)

## Troubleshooting and verification

- A proxy 404 for the whole site usually indicates a hostname mismatch. Check the browser URL against `DEPLOY_HOST` and restart the stack after changing it.
- For 419 responses, verify the public or local mode settings, clear the origin's cookies, and sign in again. Check that `/sanctum/csrf-cookie` succeeds and that requests send the XSRF header.
- If MySQL is unhealthy, inspect `deploy/compose logs mysql`. Check that the selected volume was initialized with the configured password. To verify persistence, sign in and identify a demo record, run `down` and `up -d --wait`, then verify the same record.
- Sign in with each role in a separate browser context. Exercise employee management, scheduling and attendance, leave and exchange decisions, payroll and personal payslips, and reports. Check mobile navigation and both theme settings. Verify that logout invalidates the session and a protected API call returns 401. Attendance actions can be tested during a scheduled shift window.
- A public 502 can indicate a stopped proxy or the wrong loopback port. If Cloudflare refuses to start a Quick Tunnel, check for a conflicting local tunnel configuration and check `cloudflared --version` against the official instructions.
