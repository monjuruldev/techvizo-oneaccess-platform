# Production cPanel Deployment Guide — ShieldPax

## 1. Prerequisites on cPanel

- **PHP 8.3+** with extensions: `openssl`, `pdo_mysql`, `mbstring`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `curl`, `fileinfo`, `zip`
- **MySQL 8.0+ / MariaDB 10.6+** database and user with full privileges
- **SSL / HTTPS certificate** (AutoSSL / Let's Encrypt) enabled on your ShieldPax domain (e.g., `https://shieldpass.example.com`)

## 2. Upload & Run the Laravel Web Installer

1. Run `bash scripts/build-cpanel-installer.sh` to build the installer, update patch, assets and connectors.
2. In **cPanel → Domains**, create a subdomain (e.g., `shieldpass.example.com`) and point its Document Root to `.../shieldpass/public` *(recommended)*.
   - *Fallback:* If shared cPanel forces the document root to the project folder itself, the included root `.htaccess` automatically blocks sensitive directories (`.env`, `storage/`, `vendor/`) and routes traffic to `public/`.
3. Upload `shieldpax-laravel-cpanel-installable.zip` via **cPanel File Manager** and extract it into `.../shieldpass/`.
4. Ensure the application root, `storage/` and `bootstrap/cache/` are writable by PHP. The first request generates a unique encryption key and writes `.env` before opening the installer.
5. Open `https://shieldpass.example.com/install` in your browser and complete the 4 steps:
   - **Step 1:** Verify PHP version, extensions, and directory permissions.
   - **Step 2:** Enter your Platform URL & cPanel MySQL credentials (the installer tests the connection before saving it in `.env`).
   - **Step 3:** Run production database migrations.
   - **Step 4:** Create your initial **Super Administrator** account. Submitting locks `/install` permanently (`storage/app/installed.lock` → `/install` returns 404).

## 3. Configure cPanel Cron Job (Required for Health Checks & Revocation Retries)

In **cPanel → Cron Jobs**, add a single every-minute cron job:

```cron
* * * * * cd /home/CPANEL_USER/shieldpass && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```

This powers:
- Automatic retry of pending remote WordPress session revocations (every 2 minutes)
- Automated client website health checks (every 15 minutes)
- Expired login token cleanup (every 15 minutes)
- Live Cron Heartbeat indicator visible in **System Settings**

## 4. Connect a WordPress / WooCommerce Client Website

1. In ShieldPax, open **WP Plugin** or **Integration Settings** and download `shieldpax-connect.zip`.
2. Copy your **ShieldPax API Key** (`sp_api_...`) for the target Server, Company, or Branch.
3. On the client's WordPress site, go to **Plugins → Add New → Upload Plugin**, upload `shieldpax-connect.zip`, and activate it.
4. Go to **Settings → ShieldPax Connect**, paste your ShieldPax API Key, and click **Connect Website**.
5. Assign employees and their permitted WordPress roles in **Website Access Permissions**.

## 5. Recommended Post-Install Security Hardening

- Enable **TOTP 2FA** immediately on **My Profile** and store recovery codes in your team vault.
- In **System Settings**, enable **Require 2FA for Super Administrators & Administrators** (or All Employees).
- Keep **Enforce HTTPS-Only Communication** enabled in **Integration Settings**.
- Schedule automated daily MySQL backups in cPanel / JetBackup.

## Updating an existing installation

The update patch includes application files and migrations. Back up the current installation, extract the patch into the application root, run `php artisan optimize:clear` and then run `php artisan migrate --force`. The built-in Git and ZIP updater uses an OS lock held for the entire update. The shared storage path must support file locking when serving an application on more than one worker.

For installations from an older ZIP that shipped an application key, rotate the key on the destination in a controlled change. Put the old key in `APP_PREVIOUS_KEYS`, set a fresh `APP_KEY`, rebuild config caches, and re-encrypt stored application credentials before removing the previous key. Verify connector operations and database backups before the rollout. Expect existing sessions to require a fresh sign-in.

Use the matching connector releases on client sites before enrolling new systems. Updated connectors generate signing keys locally and require HTTPS for enrollment. Previously connected installations can continue using their existing signing keys.
