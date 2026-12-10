# InternFinder

Internship management system: students find and apply for internships, companies run
the hiring pipeline (review → shortlist → interview → select → offer), and accepted
interns are allocated a company mentor. Admins verify companies, moderate postings and
watch the audit log.

- `frontend/` – React 19 + Vite + Tailwind (white / light-blue theme, left sidebar for every role)
- `backend/` – PHP 8 JSON API (`/api/...`) with MySQL/MariaDB and PHPMailer

## Phase 1 scope (this branch)

Done: registration and sign-in for students and companies, email verification, password
reset, admin company verification, posting drafts → publish (with moderation rules),
browse/filter/save postings, apply with screening questions and CV, application
pipeline with history, interviews (double-booking checks, reschedule requests, no-shows),
offers (seat limits, response deadline, auto-expiry), offer acceptance (closes other
applications), mentor allocation with ranked suggestions and capacity checks,
notifications, audit log and system settings.

Not yet (Phase 2): mentor accounts, tasks, daily logs, attendance, evaluations,
completion and certificates.

## Run it locally (XAMPP)

Needs PHP 8.1+, MySQL/MariaDB and Node 18+.

### 1. Backend

```bash
cd backend
cp .env.example .env          # then edit DB_* and, optionally, MAIL_*
php database/migrate.php --seed
php -S 127.0.0.1:8000 index.php
```

`migrate.php` creates the `internfinder` database (or whatever `DB_NAME` says), runs the
migrations and, with `--seed`, adds the demo data below. `--fresh` drops and rebuilds it.
Expiry jobs (posting deadlines, offer deadlines, internship start dates) run automatically
on API traffic at most once a minute; `php database/migrate.php --jobs` runs them by hand.

Using Apache instead: copy `backend/` to `htdocs/InternBackend` and set
`VITE_API_TARGET=http://localhost/InternBackend` in `frontend/.env.local`.

### 2. Frontend

```bash
cd frontend
npm install
npm run dev                   # http://localhost:5173
```

Vite forwards `/api` to `http://127.0.0.1:8000` (override with `VITE_API_TARGET`).

### Demo accounts (seed data)

All use the password `Password123`.

| Role | Email | Notes |
| --- | --- | --- |
| Admin | admin@internfinder.local | |
| Company | hr@techlabs.local | Verified, 3 published postings, 3 staff mentors |
| Company | hr@novaanalytics.local | Waiting for admin verification |
| Student | student@internfinder.local | Complete profile and CV |
| Student | student2@internfinder.local | Incomplete profile (cannot apply yet) |

Email is never sent to `.local` / `.test` addresses, so the demo accounts are safe to use
with real SMTP settings. Set `MAIL_ENABLED=0` to switch email off entirely.

## Security notes

- Secrets live only in `backend/.env` (git-ignored).
- Uploaded files are stored in `backend/storage/` (git-ignored) and are served only
  through `/api/files/{id}` with permission checks.
- Non-GET API requests need the `X-Requested-With: XMLHttpRequest` header (CSRF guard).
