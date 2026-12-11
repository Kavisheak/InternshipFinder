# InternFinder API

The full list of routes, with who may call each one, is in [API-ROUTES.md](API-ROUTES.md).
That file is generated from the router, so it never goes out of date:

```bash
cd backend
php database/api-docs.php           # rewrites docs/API-ROUTES.md
php database/api-docs.php --json    # prints the same list as JSON
```

This page explains the rules every route follows.

## Base URL

All routes live under `/api`, for example `GET /api/auth/me`. In development, Vite forwards
`/api` to the PHP server (`http://127.0.0.1:8000` by default).

## Signing in

- `POST /api/auth/login` with `{ "email", "password" }` starts a session and sets an
  HttpOnly cookie (`SameSite=Lax`, and `Secure` when served over HTTPS).
- Send the cookie with every request (`credentials: 'include'` in `fetch`).
- `POST /api/auth/logout` ends the session.
- A session ends after `SESSION_IDLE_MINUTES` without requests (default 120). After that,
  any call returns **401**. The web app then sends the user to the sign-in page and brings
  them back afterwards.
- Accounts are locked for a while after repeated wrong passwords.

## Roles

There are four roles: `student`, `company` (HR), `mentor` and `admin`. In API-ROUTES.md:

- **public** means no sign-in is needed.
- **any signed-in user** means every role may call the route. The handler then checks that
  the caller is linked to the record: the intern, their mentor, their company's HR, or the
  admin.
- Otherwise the listed roles are the only ones allowed.

Without a session the API returns **401**. A signed-in caller with the wrong role, or one
who is not linked to the record, gets **403**. Every 403 on an internship is written to the
audit log as `access_denied`.

## Requests

- Bodies are JSON (`Content-Type: application/json`). File uploads use `multipart/form-data`.
- Every non-GET request must send `X-Requested-With: XMLHttpRequest`. This blocks
  cross-site form posts (CSRF). Requests without it get **403**.
- Dates are `YYYY-MM-DD`. Times are stored in UTC and returned as ISO 8601 with `Z`. The
  web app shows them in the user's local time.

## Responses

A successful call returns **200** with a JSON object. Actions usually include a `message`
to show the user.

Errors look like this:

```json
{ "success": false, "message": "A sentence you can show the user." }
```

| Status | Meaning |
| --- | --- |
| 401 | Not signed in, or the session expired |
| 403 | Signed in but not allowed (or the CSRF header is missing) |
| 404 | No such record, or you may not know it exists |
| 409 | The record changed since you loaded it (see below) |
| 422 | The input is invalid or the action is not allowed in the current state |
| 429 | Too many attempts. Wait and try again |
| 500 | Server error. Details are logged, never returned (unless `APP_DEBUG=1`) |

Some errors add a `code` field the web app reacts to. For example, `checklist` means
completion needs an override reason, and `stale` means the record changed.

## Editing at the same time

Postings, the company profile, tasks and evaluations include a `version` field when you
read them. Send it back as `_version` when you save. If someone else saved in between, the
API refuses with **409** and `code: "stale"`, and nothing is overwritten. Reload and make the
change again. Leaving `_version` out skips the check, which older clients rely on.

## Rate limits

These limits apply per IP address:

| Action | Limit |
| --- | --- |
| Sign in | 30 attempts per 15 minutes |
| Register | 10 per hour |
| Forgot password | 5 per 15 minutes |

Going over returns **429**. `RATE_LIMIT=0` turns the limits off. Use it only for automated
tests.

## Files

Files are served only through `GET /api/files/{id}`. Each request checks that the caller may
see that file. Uploads are checked by their real content, not just by the file name.
CVs, reports and onboarding documents may be PDF, Word or images, up to the size limit in
admin settings.

## Background jobs

Deadlines, reminders and escalations run in `Jobs::run()`. API traffic triggers it at most
once a minute. On a quiet server, schedule `php database/migrate.php --jobs` (see
[DEPLOYMENT.md](DEPLOYMENT.md)).
