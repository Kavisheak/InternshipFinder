# Deploying InternFinder

This guide covers a single server running Apache, PHP 8.1+ and MySQL/MariaDB, such as XAMPP
on Windows or a LAMP server. The React app is built to static files. The PHP API sits next
to it.

## 1. Database

1. Create a database user just for the app. Don't use `root`:

   ```sql
   CREATE DATABASE internfinder CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'internfinder'@'localhost' IDENTIFIED BY 'a-long-random-password';
   GRANT ALL ON internfinder.* TO 'internfinder'@'localhost';
   ```

2. Build the tables. Leave out `--seed` in production, because the demo accounts share one
   known password:

   ```bash
   cd backend
   php database/migrate.php
   ```

3. Create the first admin account in the database, or run with `--seed` once, then change
   every demo password and remove the demo users.

Re-run `php database/migrate.php` after every update. It only applies new migrations.

## 2. Backend settings (`backend/.env`)

Copy `.env.example` to `.env`. For production:

```ini
DB_HOST=127.0.0.1
DB_NAME=internfinder
DB_USER=internfinder
DB_PASS=a-long-random-password

APP_URL=https://internships.example.edu        # used in email links
CORS_ORIGINS=https://internships.example.edu   # only your own site
APP_DEBUG=0                                    # never 1 in production

SESSION_IDLE_MINUTES=120                       # sign out after 2 idle hours
# RATE_LIMIT=0                                 # never set this in production

MAIL_ENABLED=1
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=…
MAIL_PASSWORD=…                                # an app password, not the account password
MAIL_FROM_NAME=InternFinder
```

`.env` holds secrets. Keep it out of git and out of the web root's public folders. Only the
web server user should be able to read it.

## 3. Build the frontend

```bash
cd frontend
npm ci
npm run build          # writes frontend/dist/
```

## 4. Apache layout

The simplest layout serves both from one site:

```
/var/www/internfinder/          (or C:\xampp\htdocs\internfinder)
├── index.html, assets/          ← contents of frontend/dist
└── api/                         ← the backend folder (index.php, src/, database/, storage/)
```

Then add rewrite rules:

- `api/.htaccess` sends every request to `index.php`:

  ```apache
  RewriteEngine On
  RewriteCond %{REQUEST_FILENAME} !-f
  RewriteRule ^ index.php [QSA,L]
  ```

- In the site root `.htaccess`, send unknown paths to `index.html` so React routes such as
  `/student/internship` work on reload:

  ```apache
  RewriteEngine On
  RewriteCond %{REQUEST_URI} !^/api/
  RewriteCond %{REQUEST_FILENAME} !-f
  RewriteRule ^ index.html [L]
  ```

- Block direct web access to anything but `api/index.php`. Visitors must never reach
  `.env`, `src/`, `database/` or `storage/`:

  ```apache
  # api/.htaccess (add above the rewrite)
  <FilesMatch "^\.">
    Require all denied
  </FilesMatch>
  RedirectMatch 404 ^/api/(src|database|storage|tests)/
  ```

Make `api/storage/` writable by the web server user. Uploaded files live there, so include
it in backups.

Using a different folder name? The API reads the path after `/api`, so the backend can live
anywhere as long as requests reach `index.php` with `/api/...` in the URL.

## 5. HTTPS

Always serve the site over HTTPS (Let's Encrypt, or the university certificate). With HTTPS:

- the session cookie is marked `Secure` automatically, and
- the API sends `Strict-Transport-Security`.

Redirect plain HTTP to HTTPS in Apache.

## 6. Scheduled jobs

Reminders, deadline expiry, escalations and scheduled announcements run on API traffic.
Schedule them anyway, so they still run at night and on quiet days.

Linux (cron, every 15 minutes):

```cron
*/15 * * * * cd /var/www/internfinder/api && php database/migrate.php --jobs >> storage/jobs.log 2>&1
```

Windows (Task Scheduler): create a task that repeats every 15 minutes and runs
`C:\xampp\php\php.exe` with the arguments `database\migrate.php --jobs`, starting in the
`api` folder.

Set the institution's time zone and the evening log-reminder time in **Admin → Settings**.

## 7. Backups

Back up nightly and keep at least 30 days:

```bash
mysqldump --single-transaction internfinder | gzip > backup-$(date +%F).sql.gz
tar czf storage-$(date +%F).tar.gz -C /var/www/internfinder/api storage
```

Test a restore on a spare database now and then.

## 8. Before going live

- [ ] `APP_DEBUG=0`, and `RATE_LIMIT` is not set
- [ ] `CORS_ORIGINS` lists only your site
- [ ] HTTPS works, and HTTP redirects to it
- [ ] Demo accounts are removed, or their passwords changed
- [ ] `.env`, `src/`, `database/` and `storage/` return 403/404 in a browser
- [ ] The scheduled job runs (check `storage/jobs.log`)
- [ ] Email works: register a test account with a real address
- [ ] Student email domains, time zone and policy windows are set in Admin → Settings
- [ ] The test suite passes against a copy: `python backend/tests/run_all.py`
