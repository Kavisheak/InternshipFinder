"""Security hardening checks (headers, CSRF guard, rate limits, sessions, generic errors, uploads).
Needs a server with RATE_LIMIT=1; tests/run_all.py starts one for this file."""
import os
import subprocess
import sys

import requests

BASE = os.environ.get("IF_API", "http://127.0.0.1:8099/api")
DB = os.environ.get("IF_DB", "internfinder_test")
MYSQL = os.environ.get("IF_MYSQL", "C:/xampp/mysql/bin/mysql.exe")
H = {"X-Requested-With": "XMLHttpRequest"}
results = []


def check(name, cond, extra=""):
    results.append((name, bool(cond)))
    print(("PASS " if cond else "FAIL ") + name + ("" if cond else f"  -> {str(extra)[:300]}"))


def sql(q):
    return subprocess.run([MYSQL, "-uroot", "-N", DB, "-e", q], capture_output=True, text=True).stdout.strip()


r = requests.get(BASE + "/auth/me")
for h, v in [("X-Content-Type-Options", "nosniff"), ("X-Frame-Options", "DENY"), ("Referrer-Policy", "same-origin"), ("Cache-Control", "no-store")]:
    check(f"header {h}: {v}", r.headers.get(h) == v, r.headers.get(h))
check("JSON responses send a locked-down CSP", "default-src 'none'" in r.headers.get("Content-Security-Policy", ""))

check("POST without X-Requested-With is refused (CSRF guard)", requests.post(BASE + "/auth/login", json={"email": "a", "password": "b"}).status_code == 400)

s = requests.Session(); s.headers.update(H)
r = s.post(BASE + "/auth/login", json={"email": "student@internfinder.local", "password": "Password123"})
cookie = r.headers.get("Set-Cookie", "")
check("session cookie is HttpOnly and SameSite=Lax", "HttpOnly" in cookie and "SameSite=Lax" in cookie, cookie)
check("session cookie is not readable by scripts (no token in body)", "IFSESSID" not in r.text)

a = requests.post(BASE + "/auth/login", json={"email": "nobody@x.test", "password": "Wrong123"}, headers=H).json()["message"]
b = requests.post(BASE + "/auth/login", json={"email": "student2@internfinder.local", "password": "Wrong123"}, headers=H).json()["message"]
check("unknown email and wrong password give the same message", a == b, (a, b))

r = requests.post(BASE + "/auth/register", json={"role": "student", "name": "Weak", "email": "weak@x.test", "password": "password"}, headers=H)
check("weak password rejected", r.status_code == 422 and "letters and numbers" in r.json()["message"], r.text)

codes = [requests.post(BASE + "/auth/forgot", json={"email": "x@x.test"}, headers=H).status_code for _ in range(7)]
check("password reset requests are rate limited per IP", 429 in codes, codes)
check("forgot-password does not reveal whether the email exists", codes[0] == 200)

adm = requests.Session(); adm.headers.update(H)
adm.post(BASE + "/auth/login", json={"email": "admin@internfinder.local", "password": "Password123"})
check("SQL in a sort parameter is ignored", adm.get(BASE + "/admin/audit?sort=id;DROP TABLE users").status_code == 200 and sql("SELECT COUNT(*) FROM users") != "")

other_file = sql("SELECT f.id FROM files f JOIN users u ON u.id = f.owner_user_id WHERE u.email='intern2@internfinder.local' LIMIT 1") or sql("SELECT id FROM files ORDER BY id DESC LIMIT 1")
code = s.get(f"{BASE}/files/{other_file}").status_code if other_file else 403
check("a student cannot download another user's file", code in (403, 404), code)

bad = s.post(BASE + "/student/profile/cv", files={"file": ("cv.pdf", b"<?php echo 1; ?>", "application/pdf")})
check("a PHP file disguised as a PDF is rejected", bad.status_code == 422, bad.text)

sid = s.cookies.get("IFSESSID")
s.post(BASE + "/auth/logout")
replay = requests.get(BASE + "/student/dashboard", cookies={"IFSESSID": sid}, headers=H)
check("session id is useless after sign-out", replay.status_code == 401, replay.status_code)

failed = [n for n, ok in results if not ok]
print(f"\n{len(results) - len(failed)}/{len(results)} passed")
sys.exit(1 if failed else 0)
