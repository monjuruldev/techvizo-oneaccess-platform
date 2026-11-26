# Production cPanel Deployment Guide — Techvizo/RMB OneAccess

## 1. Prerequisites on cPanel

- **PHP 8.3+** with extensions: `openssl`, `pdo_mysql`, `mbstring`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `curl`, `fileinfo`, `zip`
- **MySQL 8.0+ / MariaDB 10.6+** database and user with full privileges
- **SSL / HTTPS certificate** (AutoSSL / Let's Encrypt) enabled on your OneAccess domain (e.g., `https://oneaccess.techvizo.com`)

## 2. Upload & Run the Laravel Web Installer

1. Build (or grab) `dist/oneaccess-laravel-cpanel-installable.zip`.
2. In **cPanel → Domains**, create a subdomain (e.g., `oneaccess.techvizo.com`) and point its Document Root to `.../oneaccess/public` *(recommended)*.
   - *Fallback:* If shared cPanel forces the document root to the project folder itself, the included root `.htaccess` automatically blocks sensitive directories (`.env`, `storage/`, `vendor/`) and routes traffic to `public/`.
3. Upload `oneaccess-laravel-cpanel-installable.zip` via **cPanel File Manager** and extract it into `.../oneaccess/`.
4. Ensure `storage/` and `bootstrap/cache/` are writable (`755` or `775`).
5. Open `https://oneaccess.techvizo.com/install` in your browser and complete the 4 steps:
   - **Step 1:** Verify PHP version, extensions, and directory permissions.
   - **Step 2:** Enter your Platform URL & cPanel MySQL credentials (live connection is tested before saving `.env` and generating `APP_KEY`).
   - **Step 3:** Run production database migrations.
   - **Step 4:** Create your initial **Super Administrator** account. Submitting locks `/install` permanently (`storage/app/installed.lock` → `/install` returns 404).

## 3. Configure cPanel Cron Job (Required for Health Checks & Revocation Retries)

In **cPanel → Cron Jobs**, add a single every-minute cron job:

```cron
* * * * * cd /home/CPANEL_USER/oneaccess && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```

This powers:
- Automatic retry of pending remote WordPress session revocations (every 2 minutes)
- Automated client website health checks (every 15 minutes)
- Expired login token cleanup (every 15 minutes)
- Live Cron Heartbeat indicator visible in **System Settings**

## 4. Connect a WordPress / WooCommerce Client Website

1. In OneAccess, open **Integration Settings** and download `techvizo-rmb-connect.zip`.
2. In **Client Websites**, click **Add Client Website**, enter the site's HTTPS URL, and copy the one-time **Site Key** + **Pairing Token**.
3. On the client's WordPress site, go to **Plugins → Add New → Upload Plugin**, upload `techvizo-rmb-connect.zip`, and activate it.
4. Go to **Settings → OneAccess Connect**, paste your OneAccess Platform URL, Site Key, and Pairing Token, and click **Pair & Connect with OneAccess**.
5. Assign employees and their permitted WordPress roles in **Website Access Permissions**.

## 5. Recommended Post-Install Security Hardening

- Enable **TOTP 2FA** immediately on **My Profile** and store recovery codes in your team vault.
- In **System Settings**, enable **Require 2FA for Super Administrators & Administrators** (or All Employees).
- Keep **Enforce HTTPS-Only Communication** enabled in **Integration Settings**.
- Schedule automated daily MySQL backups in cPanel / JetBackup.
