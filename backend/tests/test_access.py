"""Spec 15.10: no user can reach data outside their role. Calls every API route as an anonymous visitor and as
each role that is NOT allowed, and expects 401 / 403. Run through tests/run_all.py."""
import json
import os
import re
import subprocess
import sys

import requests

BASE = os.environ.get("IF_API", "http://127.0.0.1:8099/api")
DB = os.environ.get("IF_DB", "internfinder_test")
BACKEND = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
H = {"X-Requested-With": "XMLHttpRequest"}
USERS = {"student": "student@internfinder.local", "company": "hr@techlabs.local", "mentor": "sachini@techlabs.local", "admin": "admin@internfinder.local"}

routes = json.loads(subprocess.run(["php", "database/api-docs.php", "--json"], cwd=BACKEND, capture_output=True, text=True,
                                   env={**os.environ, "DB_NAME": DB}).stdout)
sessions = {}
for role, email in USERS.items():
    s = requests.Session(); s.headers.update(H)
    assert s.post(BASE + "/auth/login", json={"email": email, "password": "Password123"}).status_code == 200, role
    sessions[role] = s
anon = requests.Session(); anon.headers.update(H)

checked, bad = 0, []
for r in routes:
    path = BASE + re.sub(r"\{\w+\}", "1", r["path"])
    call = lambda s: s.request(r["method"], path, json={} if r["method"] != "GET" else None)
    if r["roles"] is None:
        continue
    code = call(anon).status_code
    checked += 1
    if code != 401:
        bad.append(f"anonymous {r['method']} {r['path']} -> {code}")
    if r["roles"] == "*":
        continue
    for role, s in sessions.items():
        if role in r["roles"]:
            continue
        code = call(s).status_code
        checked += 1
        if code != 403:
            bad.append(f"{role} {r['method']} {r['path']} -> {code}")

for b in bad:
    print("FAIL " + b)
print(f"PASS {checked - len(bad)} of {checked} denied calls across {len(routes)} routes")
print(f"\n{checked - len(bad)}/{checked} passed")
sys.exit(1 if bad else 0)
