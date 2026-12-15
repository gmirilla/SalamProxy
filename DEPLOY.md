# SalamProxy — Deployment Guide

SalamProxy sits on a Nigerian VPS and does three jobs:

1. Forwards API calls that Namecheap (US-hosted) cannot reach directly (e.g. NPF eCMR at cmrapp.npf.gov.ng).
2. Serves read-only Elite (Odoo Postgres) lookups to SalamOnline.
3. Submits policy data to the **NAICOM** API and tracks every submission, with an admin panel at `/admin` (Filament, MySQL).

Sections 1-3 and 5 below are updated for job 3. See `docs/naicom-sync-plan.md` for the design.

---

## 1. VPS Requirements

| Item | Minimum | Notes |
|------|---------|-------|
| Location | **Nigeria** (HostNowNow, QServers, Whogohost) | NAICOM may require the VPS IP to be whitelisted |
| OS | Ubuntu 22.04 LTS | |
| RAM | **1 GB** (works; 2 GB is comfortable) | See section 2b for the tuning that makes 1 GB safe |
| Swap | 1 GB | Safety net, not a substitute for RAM |
| PHP | **8.3 or newer** | `composer.json` requires `^8.3`. Ubuntu 22.04 ships 8.1, so use the Ondrej PPA |
| Database | MySQL 8 on the same VPS | App data only (ledger, users, code maps). Elite stays on its own server |

PHP extensions: `curl mbstring xml zip intl mysql pgsql` (`pgsql` is for the Elite connection, `intl` is needed by Filament).

---

## 2. Server Setup (run as root or sudo user)

```bash
# PHP 8.3 (Ubuntu 22.04 does not ship it)
apt update && apt install -y software-properties-common
add-apt-repository -y ppa:ondrej/php && apt update

apt install -y nginx mysql-server supervisor unzip git \
  php8.3-fpm php8.3-cli php8.3-curl php8.3-mbstring php8.3-xml php8.3-zip \
  php8.3-intl php8.3-mysql php8.3-pgsql

# Composer
curl -sS https://getcomposer.org/installer | php
mv composer.phar /usr/local/bin/composer

# 1 GB swap
fallocate -l 1G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile
echo '/swapfile none swap sw 0 0' >> /etc/fstab
```

### 2b. Memory tuning for a 1 GB VPS

Rough budget: OS 200 MB, MySQL 200 MB, PHP-FPM 250 MB, queue worker 100 MB, nginx 20 MB, headroom.

**MySQL** — `/etc/mysql/conf.d/low-memory.cnf`:

```ini
[mysqld]
innodb_buffer_pool_size = 128M
performance_schema      = OFF
max_connections         = 30
```

**PHP-FPM** — in `/etc/php/8.3/fpm/pool.d/www.conf`:

```ini
pm = ondemand
pm.max_children = 4
pm.process_idle_timeout = 20s
```

Enable OPcache in `/etc/php/8.3/fpm/conf.d/10-opcache.ini` (`opcache.enable=1`).

Measured: the heaviest jobs (`naicom:dry-run-motor` over all 21,570 vehicles, `naicom:refresh-data-gaps`) both complete within PHP's 128 MB limit.

### 2c. Create the app database

```sql
CREATE DATABASE salamproxy CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'salamproxy'@'localhost' IDENTIFIED BY '<long random password>';
GRANT ALL ON salamproxy.* TO 'salamproxy'@'localhost';
```

---

## 3. Deploy the App

```bash
cd /var/www
git clone <your-repo-url> SalamProxy   # or upload via SFTP
cd SalamProxy

composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

---

## 4. Configure .env

Open `.env` and fill in:

```env
APP_URL=https://proxy.yourdomain.com
APP_ENV=production
APP_DEBUG=false

PROXY_SECRET=          # generate below — must match SalamOnline .env
eMCR_URL=https://cmrapp.npf.gov.ng/
eMCR_USERNAME=<<user_name>>
eMCR_PASSWORD=<<secret>>

# App database (MySQL on this VPS)
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=salamproxy
DB_USERNAME=salamproxy
DB_PASSWORD=<<db password>>
QUEUE_CONNECTION=database

# Elite (Odoo Postgres), read-only role
DB_HOST_ELITE=...
DB_PORT_ELITE=...
DB_DATABASE_ELITE=...
DB_USERNAME_ELITE=...
DB_PASSWORD_ELITE=...

# Basic auth for /elite/updates (BOTH required; if either is empty the page stays locked)
AUDIT_LOG_USERNAME=
AUDIT_LOG_PASSWORD=

# NAICOM. UAT shown; production uses different hosts AND credentials
NAICOM_USER_SERVICE_URL=https://user-service-uat.naicom.gov.ng/naicom-user-service/api
NAICOM_GATEWAY_URL=https://gateway-service-uat.naicom.gov.ng/naicom-gateway-service/api
NAICOM_CLIENT_ID=
NAICOM_CLIENT_SECRET=
NAICOM_COMPANY_CODE=
```

The Elite variable names are defined in `config/database.php`; `DB_SSLMODE_ELITE` is optional (default `prefer`).

> **Security note:** an earlier commit (`7119296`) in this repo's history contained the
> real NPF eCMR username/password in plaintext. Rotate that NPF account's password if
> you haven't already, and never put real secrets in tracked files — only in `.env`,
> which is gitignored. Consider purging commit `7119296` from history (e.g. with
> `git filter-repo`) if this repo has ever been shared or pushed anywhere.

**Generate the shared secret** (run once, copy to both apps):
```bash
php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
```

**Go-live order for the NAICOM settings:** keep the UAT values until Compliance signs off. Production needs its own hosts, credentials, company code and product approval codes.

---

## 5. File Permissions

```bash
chown -R www-data:www-data /var/www/SalamProxy
chmod -R 775 /var/www/SalamProxy/storage /var/www/SalamProxy/bootstrap/cache
```

---

## 5b. Database, panel assets, first users

```bash
cd /var/www/SalamProxy
php artisan migrate --force              # take a database backup first on updates
php artisan filament:assets              # admin panel CSS/JS (not stored in git)

# Admin panel users: roles are operations, audit, compliance, it
php artisan panel:user "Full Name" name@example.com it

# Reference data and queues (read-only on Elite)
php artisan naicom:sync-codes --workbook="docs/NAICOM CODES DECEMBER.xlsx" \
  --currencies="docs/<currencies csv>" --map
php artisan naicom:refresh-data-gaps

# Cache config for speed. Do this last, and again after every .env change
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

**Production-only codes:** the seeded product mappings are for UAT. In production, enter the real product approval codes, benefit codes, cover scope and premium frequency under *NAICOM code maps* in the panel before enabling any sending.

---

## 5c. Queue worker and scheduler

The panel's Retry button and the nightly refresh need both.

`/etc/supervisor/conf.d/salamproxy-worker.conf`:

```ini
[program:salamproxy-worker]
command=php /var/www/SalamProxy/artisan queue:work --sleep=3 --tries=1 --max-jobs=200 --max-time=3600 --memory=96
user=www-data
autostart=true
autorestart=true
stopwaitsecs=3600
```

```bash
supervisorctl reread && supervisorctl update
```

Cron (`crontab -u www-data -e`):

```
* * * * * cd /var/www/SalamProxy && php artisan schedule:run >> /dev/null 2>&1
```

The schedule currently refreshes the "needs customer data" list at 02:00 daily. After each deploy run `supervisorctl restart salamproxy-worker` so it picks up new code.

---

## 6. Nginx Config

Create `/etc/nginx/sites-available/salamproxy`:

```nginx
server {
    listen 80;
    server_name proxy.yourdomain.com;
    root /var/www/SalamProxy/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    # Admin panel: customer data lives here. Limit it to known addresses.
    location /admin {
        # allow <office or VPN IP>;
        # deny all;
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

Uncomment the `allow`/`deny` lines once you know the office or VPN address, or add Filament's two-factor login as a second layer.

```bash
ln -s /etc/nginx/sites-available/salamproxy /etc/nginx/sites-enabled/
nginx -t && systemctl reload nginx
```

---

## 7. SSL Certificate (free, auto-renews)

```bash
apt install -y certbot python3-certbot-nginx
certbot --nginx -d proxy.yourdomain.com
```

The admin panel must only be used over HTTPS.

---

## 8. Configure SalamOnline (Namecheap)

Add to `SalamOnline/.env`:

```env
PROXY_URL=https://proxy.yourdomain.com
PROXY_SECRET=          # same value as proxy .env
```

Then update `EcmrController.php` — replace the direct NPF calls with:

```php
$proxyHttp = Http::withHeaders(['X-Proxy-Secret' => env('PROXY_SECRET')])->timeout(30);

// Login
$response   = $proxyHttp->post(env('PROXY_URL') . '/api/ecmr/login');
$jsonObject = json_decode($response->body());

// Lookup
$querysearch = $proxyHttp->get(env('PROXY_URL') . '/api/ecmr/lookup', [
    'token' => $jsonObject->data->token,
    'regno' => $ecmr_check,
]);
```

---

## 9. Test It

```bash
# From any machine — should return a token JSON
curl -s -X POST https://proxy.yourdomain.com/api/ecmr/login \
  -H "X-Proxy-Secret: your-secret-here"
```

A `401` means wrong secret. A `502` means the proxy reached the VPS but NPF is still
unreachable. A `200` with a token means everything is working.

Other checks:

```bash
curl -s -o /dev/null -w "%{http_code}\n" https://proxy.yourdomain.com/elite/updates   # must be 401
curl -s -o /dev/null -w "%{http_code}\n" https://proxy.yourdomain.com/admin/login      # 200 (or 403 outside the allowlist)
php artisan test                                                                        # on a staging copy, not production
```

---

## 10. Backups

The app database holds customer names, phone numbers and emails (the "needs customer data" list) and the NAICOM payloads. Back it up nightly and encrypt the backups:

```bash
mysqldump --single-transaction salamproxy | gzip | gpg --encrypt -r <key id> > /backups/salamproxy-$(date +%F).sql.gz.gpg
```

Keep them off the VPS as well, and delete old ones on a schedule agreed with Compliance.

---

## 11. Updating an existing deployment

```bash
cd /var/www/SalamProxy
git pull
composer install --no-dev --optimize-autoloader
# back up the database, then:
php artisan migrate --force
php artisan filament:assets
php artisan config:cache && php artisan route:cache && php artisan view:cache
supervisorctl restart salamproxy-worker
```

---

## Adding More Blocked APIs

1. Add a method to `app/Http/Controllers/ProxyController.php`
2. Add a route to `routes/api.php` inside the `proxy.auth` middleware group
3. Add the API credentials to `.env` on the proxy server
4. Call the new proxy route from SalamOnline instead of the blocked API directly
