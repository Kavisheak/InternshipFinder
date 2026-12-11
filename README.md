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

## Phase 2 scope

Done: mentor logins (HR invites a staff member; the invite link is shown when email is
off), a shared internship workspace for the intern, mentor, HR and admin, with these tabs:
onboarding checklist, check-in/out and attendance (late after the grace time, mentor
corrections up to 14 days back), leave with an allowance (mentor approves short leave,
longer leave goes to HR), tasks (planner with repeats, skips weekends, holidays and leave,
workload warnings; submit, review, revise), daily logs (grace day, auto-approval),
feedback, mid-term and final evaluations (self and mentor, HR approves), final report and
feedback survey, requests (extension, mentor change, early end, ...), HR actions (hold,
resume, extend, end early, terminate, complete), the completion checklist and final
score, certificates (preview, issue, revoke, reissue, print to PDF, QR code) with a public
verification page at `/verify`, certificate registers for HR and admin, and company holidays.

Assumptions:
- Final score = mentor evaluations 70% + daily-log submission 15% + final report 15%
  (the weights are admin settings and must add up to 100). Within the evaluation part,
  the mid-term counts 30% and the final 70%.
- One "mentor" role covers both the supervisor and the mentor in the spec.
- Certificates are printed to PDF from the browser (no server-side PDF library).

## Phase 3 scope

Done:
- **Messages.** Each internship has two chat threads: intern ↔ mentor and intern ↔ company
  HR. HR and the admin can read the mentor thread; the mentor cannot see the HR thread.
  There is a Messages inbox in the side menu with an unread badge, a Messages tab in the
  workspace, file attachments, and a notification when a new unread run starts.
- **Disputes.** Interns can dispute an evaluation, an attendance day or a termination.
  The deadline window is an admin setting (7 days by default). HR must respond within
  the response window (5 working days by default), or the dispute goes to the admin
  automatically. After HR decides, the intern can appeal once to the admin, whose
  decision is final. An upheld evaluation dispute can send the evaluation back to the
  mentor for revision.
- **Confidential problem reports.** Interns, mentors and HR can report a problem about an
  internship, a posting ("Report this posting") or something general. Only the admin
  sees and decides these reports.
- **Reports.**
  - Admin: placements by month, hiring funnel, per-company outcomes, mentor workload,
    evaluation averages, company ratings, and dropout reasons.
  - HR: hiring funnel per posting, offer acceptance, days to hire, mentor load, and an
    intern performance table.
  - Mentor: intern progress, sorted by risk.
  - Every table exports to CSV, and every report has a print-to-PDF layout.
- **Announcements.**
  - Who can send to whom: the admin to everyone or one role; HR to its interns and/or
    mentors, optionally for one posting; mentors to their interns.
  - Announcements can be scheduled, have an expiry date and an "important" level, and
    can be sent by email as well. They can be edited or withdrawn.
  - They show as a dismissible banner and in notifications.
- Dashboards show alerts for open and overdue disputes (HR) and for cases that need a
  decision (admin).

Assumptions:
- Disputes are about evaluations, attendance and terminations, the three decisions the
  spec lets interns contest. Everything else is a problem report.
- Messages refresh every 10 seconds (polling, no websockets), which suits XAMPP hosting.

## Phase 4 scope

Phase 4 covers the spec's last build step: every Section 10 situation, security hardening,
tests and deployment.

- **Situations.** Every row of Section 10 is handled. [docs/SITUATIONS.md](docs/SITUATIONS.md)
  lists each row, how it is met, and the test that covers it. New in this phase:
  - pending approval for student emails outside the institution list
  - CSV bulk import of students with a row-by-row report
  - manual placements
  - company warnings for prohibited postings
  - auto-closing applications when a posting closes, with notices about material changes
    and free withdrawal
  - start confirmation, start-date changes and cancellation before the start
  - interrupted placements, with completed days carried over to a new placement
  - an admin review case for every termination
  - reminders for stale applications, late allocations, evening logs, slow reviews and
    overdue evaluations
- **Security.**
  - Login, register and password reset are rate-limited.
  - Sessions end after 2 idle hours.
  - Security headers are sent (frame blocking, CSP on API responses, HSTS on HTTPS).
  - Edits are protected by optimistic locking.
  - Download file names are sanitised.
  - The web app shows a 403 page, and denied access is written to the audit log.
  - Unsent daily logs and applications are kept as local drafts.
- **Docs.**
  - [docs/API.md](docs/API.md): API conventions.
  - [docs/API-ROUTES.md](docs/API-ROUTES.md): every route, generated with
    `php backend/database/api-docs.php`.
  - [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md): Apache, `.env`, HTTPS, scheduled jobs and
    backups.

Assumptions:
- Coordinator duties go to the admin, and to HR for mentor allocation. There is one
  evaluator, the company mentor, so the "mentor vs supervisor" rows do not apply.
- Sessions use secure cookies with an idle timeout instead of refresh tokens.

## Tests

The API suites run against a throwaway database (`internfinder_test`) on a private port.
Your normal database is never touched.

```bash
pip install requests
python backend/tests/run_all.py            # every suite
python backend/tests/run_all.py phase4     # just one
```

| Suite | What it checks |
| --- | --- |
| `test_phase1.py` – `test_phase3.py` | The full workflow, from registration to certificate |
| `test_phase4.py` | The Section 10 situations added in Phase 4 |
| `test_access.py` | Every route, for every role: 401 without sign-in and 403 for the wrong role |
| `test_security.py` | Headers, CSRF, cookies, rate limits, SQL injection, file access and uploads |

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
The same jobs move overdue disputes to the admin and deliver scheduled announcements, so
on a quiet server you can schedule `--jobs` with cron or Task Scheduler.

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
| Mentor | sachini@techlabs.local | Mentors Nethmi (running internship) |
| Mentor | dilan@techlabs.local | Mentored Kavindu (finished internship) |
| Intern | intern@internfinder.local | Nethmi: internship running for about 6 weeks, with chat messages and an open attendance dispute |
| Intern | intern2@internfinder.local | Kavindu: finished, waiting for HR to complete it and issue the certificate |

Email is never sent to `.local` / `.test` addresses, so the demo accounts are safe to use
with real SMTP settings. Set `MAIL_ENABLED=0` to switch email off entirely.

## Security notes

- Secrets live only in `backend/.env` (git-ignored).
- Uploaded files are stored in `backend/storage/` (git-ignored) and are served only
  through `/api/files/{id}` with permission checks.
- Non-GET API requests need the `X-Requested-With: XMLHttpRequest` header (CSRF guard).
- See [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) for the production checklist.
