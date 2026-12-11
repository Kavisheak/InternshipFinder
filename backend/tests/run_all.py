"""Run every API test suite against a throwaway database and a private PHP server, then clean up.

    python tests/run_all.py            all suites
    python tests/run_all.py phase4     only suites whose name contains "phase4"

Needs PHP and MySQL/MariaDB (XAMPP) and `pip install requests`. Uses the database named in IF_DB
(default internfinder_test), which is dropped and rebuilt for every suite and removed at the end.
Your normal database is never touched.
"""
import os
import subprocess
import sys
import time

import requests

HERE = os.path.dirname(os.path.abspath(__file__))
BACKEND = os.path.dirname(HERE)
DB = os.environ.setdefault("IF_DB", "internfinder_test")
PORT = int(os.environ.get("IF_PORT", "8099"))
MYSQL = os.environ.setdefault("IF_MYSQL", "C:/xampp/mysql/bin/mysql.exe")
os.environ["IF_API"] = f"http://127.0.0.1:{PORT}/api"
if "test" not in DB:
    sys.exit(f"Refusing to run: IF_DB={DB} does not look like a test database.")

SUITES = ["test_phase1.py", "test_phase2.py", "test_phase3.py", "test_phase4.py", "test_access.py", "test_security.py"]
wanted = [s for s in SUITES if not sys.argv[1:] or any(a in s for a in sys.argv[1:])]
env = {**os.environ, "DB_NAME": DB, "MAIL_ENABLED": "0"}


def reseed():
    r = subprocess.run(["php", "database/migrate.php", "--fresh", "--seed"], cwd=BACKEND, env=env, capture_output=True, text=True)
    if r.returncode:
        sys.exit("Could not build the test database:\n" + r.stdout + r.stderr)


def start_server(rate_limit):
    log = open(os.path.join(HERE, "server.log"), "a")
    p = subprocess.Popen(["php", "-S", f"127.0.0.1:{PORT}", "index.php"], cwd=BACKEND, env={**env, "RATE_LIMIT": rate_limit}, stdout=log, stderr=log)
    for _ in range(50):
        try:
            requests.get(os.environ["IF_API"] + "/meta", timeout=1)
            return p
        except requests.RequestException:
            time.sleep(0.2)
    p.kill()
    sys.exit("The PHP test server did not start.")


summary, server, mode = [], None, None
try:
    for suite in wanted:
        need = "1" if suite == "test_security.py" else "0"
        if mode != need:
            if server:
                server.terminate(); server.wait()
            server, mode = start_server(need), need
        reseed()
        print(f"\n===== {suite}")
        r = subprocess.run([sys.executable, os.path.join(HERE, suite)], env=env, capture_output=True, text=True)
        out = r.stdout.strip().splitlines()
        for line in out:
            if line.startswith("FAIL"):
                print(line)
        print(out[-1] if out else r.stderr[-2000:])
        summary.append((suite, r.returncode == 0, out[-1] if out else "crashed"))
finally:
    if server:
        server.terminate(); server.wait()
    subprocess.run([MYSQL, "-uroot", "-e", f"DROP DATABASE IF EXISTS `{DB}`"], capture_output=True)

print("\n===== summary")
for suite, ok, line in summary:
    print(f"{'ok  ' if ok else 'FAIL'} {suite:22} {line}")
sys.exit(0 if all(ok for _, ok, _ in summary) else 1)
