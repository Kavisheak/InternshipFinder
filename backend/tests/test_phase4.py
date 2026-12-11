"""Phase 4: the remaining Section 10 situations. Run through tests/run_all.py (throwaway database and server)."""
import datetime as dt
import os
import subprocess
import sys
import time

import requests

BASE = os.environ.get("IF_API", "http://127.0.0.1:8099/api")
DB = os.environ.get("IF_DB", "internfinder_test")
MYSQL = os.environ.get("IF_MYSQL", "C:/xampp/mysql/bin/mysql.exe")
BACKEND = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
PW = "Password123"
H = {"X-Requested-With": "XMLHttpRequest"}
results = []


def check(name, cond, extra=""):
    results.append((name, bool(cond)))
    print(("PASS " if cond else "FAIL ") + name + ("" if cond else f"  -> {str(extra)[:500]}"))


def sql(q):
    return subprocess.run([MYSQL, "-uroot", "-N", DB, "-e", q], capture_output=True, text=True).stdout.strip()


def jobs():
    subprocess.run(["php", "database/migrate.php", "--jobs"], cwd=BACKEND, env={**os.environ, "DB_NAME": DB, "MAIL_ENABLED": "0"}, capture_output=True)


def session(email, pw=PW):
    s = requests.Session()
    s.headers.update(H)
    r = s.post(BASE + "/auth/login", json={"email": email, "password": pw})
    assert r.status_code == 200, (email, r.text)
    return s


def notified(email, text):
    return sql(f"SELECT COUNT(*) FROM notifications n JOIN users u ON u.id = n.user_id WHERE u.email = '{email}' AND n.title LIKE '%{text}%'") != "0"


today = dt.date.today()
admin, hr = session("admin@internfinder.local"), session("hr@techlabs.local")
intern, stu, stu2 = session("intern@internfinder.local"), session("student@internfinder.local"), session("student2@internfinder.local")
A = int(sql("SELECT i.id FROM internships i JOIN users u ON u.id=i.student_id WHERE u.email='intern@internfinder.local'"))
TECH = int(sql("SELECT id FROM companies WHERE registration_no IS NOT NULL AND name LIKE 'TechLabs%'"))
STU2 = int(sql("SELECT id FROM users WHERE email='student2@internfinder.local'"))
NETHMI = int(sql("SELECT id FROM users WHERE email='intern@internfinder.local'"))
DILAN = int(sql("SELECT s.id FROM staff s WHERE s.email='dilan@techlabs.local'"))

# ---------------------------------------------------------------- A. registration and accounts
r = admin.put(BASE + "/admin/settings", json={"student_email_domains": "uom.lk"})
check("A: admin sets institution email domains", r.status_code == 200, r.text)
anon = requests.Session(); anon.headers.update(H)
r = anon.post(BASE + "/auth/register", json={"role": "student", "name": "Outside Person", "email": "outside@gmail.com", "password": "Password123"})
check("A: non-institution student email -> account pending", r.status_code == 200 and r.json().get("pending") is True, r.text)
r = anon.post(BASE + "/auth/login", json={"email": "outside@gmail.com", "password": "Password123"})
check("A: pending account cannot sign in", r.status_code == 403 and "approval" in r.json()["message"], r.text)
check("A: admin notified about pending student", notified("admin@internfinder.local", "waiting for approval"))
r = anon.post(BASE + "/auth/register", json={"role": "student", "name": "Inside Person", "email": "inside@uom.lk", "password": "Password123"})
check("A: institution email -> active immediately", r.status_code == 200 and r.json().get("user"), r.text)
pend = int(sql("SELECT id FROM users WHERE email='outside@gmail.com'"))
check("A: admin approves pending student", admin.post(f"{BASE}/admin/users/{pend}/status", json={"action": "approve"}).status_code == 200)
check("A: approved student can sign in", requests.post(BASE + "/auth/login", json={"email": "outside@gmail.com", "password": "Password123"}, headers=H).status_code == 200)
admin.put(BASE + "/admin/settings", json={"student_email_domains": ""})
r = anon.post(BASE + "/auth/register", json={"role": "company", "name": "Dup Co", "email": "dup@co.test", "password": "Password123",
                                            "company_name": "Dup Co", "registration_no": sql(f"SELECT registration_no FROM companies WHERE id={TECH}")})
check("A: duplicate registration number blocked with support message", r.status_code == 422 and "support" in r.json()["message"], r.text)

r = admin.post(f"{BASE}/admin/companies/{TECH}/status", json={"status": "suspended", "reason": "Document check"})
check("A: company suspended", r.status_code == 200, r.text)
check("A: suspended company's placements continue", sql(f"SELECT status FROM internships WHERE id={A}") == "active")
titles = [p["company_name"] for p in stu.get(BASE + "/student/postings").json()["postings"]]
check("A: suspended company's postings are hidden", not any(t.startswith("TechLabs") for t in titles), titles)
admin.post(f"{BASE}/admin/companies/{TECH}/status", json={"status": "verified", "reason": "OK"})

# ---------------------------------------------------------------- J. optimistic locking
P = int(sql(f"SELECT id FROM postings WHERE company_id={TECH} AND status='published' ORDER BY id LIMIT 1"))
d = hr.get(f"{BASE}/company/postings/{P}").json()["posting"]
body = {k: d.get(k) for k in ["title", "description", "responsibilities", "required_skills", "preferred_skills", "eligibility_degree", "eligibility_min_year",
                               "eligibility_min_gpa", "seats", "mode", "location", "duration_weeks", "start_date", "stipend_amount", "working_hours", "deadline", "screening_questions"]}
body["department_id"] = d.get("department_id")
r = hr.put(f"{BASE}/company/postings/{P}", json={**body, "_version": d["version"]})
check("J: save with current version works", r.status_code == 200, r.text)
time.sleep(1.1)  # versions are second-precision timestamps
hr.put(f"{BASE}/company/postings/{P}", json=body)  # someone else saves in between
r = hr.put(f"{BASE}/company/postings/{P}", json={**body, "_version": d["version"]})
check("J: save with a stale version -> 409 refresh", r.status_code == 409 and r.json().get("code") == "stale", r.text)

# ---------------------------------------------------------------- B. posting changes
r = stu.post(f"{BASE}/student/postings/{P}/apply", json={"cover_letter": "Keen to join", "answers": ["yes"] * 5})
check("B: student applies", r.status_code == 200, r.text)
d = hr.get(f"{BASE}/company/postings/{P}").json()["posting"]
r = hr.put(f"{BASE}/company/postings/{P}", json={**body, "location": "Kandy", "_version": d["version"]})
check("B: material change saved", r.status_code == 200 and "told" in r.json()["message"], r.text)
check("B: applicants notified of the material change", notified("student@internfinder.local", "has changed"))
apps = stu.get(BASE + "/student/applications").json()["applications"]
mine = next(a for a in apps if a["posting_id"] == P)
check("B: application allows free withdrawal", mine["posting_changed"] and mine["can_withdraw"], mine)
d = hr.get(f"{BASE}/company/postings/{P}").json()["posting"]
old_deadline = dt.date.fromisoformat(d["deadline"])
new_deadline = min(old_deadline + dt.timedelta(days=5), dt.date.fromisoformat(d["start_date"])).isoformat() if d.get("start_date") else (old_deadline + dt.timedelta(days=5)).isoformat()
r = hr.put(f"{BASE}/company/postings/{P}", json={**body, "location": "Kandy", "deadline": new_deadline, "_version": d["version"]})
check("B: deadline extended", r.status_code == 200, r.text)
check("B: applicants told about the extension", notified("student@internfinder.local", "Deadline extended"))
r = hr.post(f"{BASE}/company/postings/{P}/action", json={"action": "close", "reason": "Role on hold"})
check("B: company closes a live posting", r.status_code == 200 and "open application" in r.json()["message"], r.text)
check("B: open applications auto-closed", sql(f"SELECT status FROM applications WHERE id={mine['id']}") == "auto_closed")
check("B: student told the application closed", notified("student@internfinder.local", "Application closed"))
P2 = int(sql(f"SELECT id FROM postings WHERE company_id={TECH} AND status='published' ORDER BY id LIMIT 1"))
r = admin.post(f"{BASE}/admin/postings/{P2}/review", json={"decision": "close", "reason": "Asks for a payment to apply", "prohibited": True})
check("B: admin takes down prohibited content", r.status_code == 200, r.text)
check("B: company warned (warning count 1)", sql(f"SELECT warnings FROM companies WHERE id={TECH}") == "1")
check("B: company notified of the warning", notified("hr@techlabs.local", "prohibited content"))

# ---------------------------------------------------------------- C. unopened applications
P3 = int(sql(f"SELECT id FROM postings WHERE company_id={TECH} AND status='published' ORDER BY id LIMIT 1") or 0)
app_id = sql("SELECT id FROM applications WHERE status='submitted' ORDER BY id LIMIT 1")
if not app_id and P3:
    stu.post(f"{BASE}/student/postings/{P3}/apply", json={"cover_letter": "Hi", "answers": ["yes"] * 5})
    app_id = sql("SELECT id FROM applications WHERE status='submitted' ORDER BY id LIMIT 1")
check("C: have an unopened application", app_id, app_id)
sql(f"UPDATE applications SET created_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 DAY), stale_notice = 0 WHERE id={app_id}")
jobs()
check("C: company reminded after 14 days", sql(f"SELECT stale_notice FROM applications WHERE id={app_id}") == "1" and notified("hr@techlabs.local", "waiting more than"))
sql(f"UPDATE applications SET created_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 22 DAY) WHERE id={app_id}")
jobs()
check("C: admin alerted at 21 days", sql(f"SELECT stale_notice FROM applications WHERE id={app_id}") == "2" and notified("admin@internfinder.local", "has not opened"))

# ---------------------------------------------------------------- D. manual placement + E. allocation escalation
opts = admin.get(BASE + "/admin/placements/options").json()
check("D: placement options list students without a live internship", any(s["value"] == STU2 for s in opts["students"]) and not any(s["value"] == NETHMI for s in opts["students"]))
start = (today + dt.timedelta(days=10)).isoformat()
end = (today + dt.timedelta(days=100)).isoformat()
r = admin.post(BASE + "/admin/placements", json={"student_id": STU2, "company_id": TECH, "title": "QA Intern", "start_date": start, "end_date": end, "verification": "Signed letter from HR"})
check("D: admin creates a manual placement", r.status_code == 200, r.text)
M = r.json()["id"]
check("D: manual placement is Awaiting mentor", sql(f"SELECT CONCAT(status,'/',manual) FROM internships WHERE id={M}") == "awaiting_mentor/1")
check("D: second placement for the same student blocked", admin.post(BASE + "/admin/placements", json={"student_id": STU2, "company_id": TECH, "title": "X", "start_date": start, "end_date": end, "verification": "x"}).status_code == 409)
sql(f"UPDATE internships SET created_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 6 DAY) WHERE id={M}")
jobs()
check("E: no mentor after 5 days -> HR and admin alerted", sql(f"SELECT allocation_escalated FROM internships WHERE id={M}") == "1" and notified("admin@internfinder.local", "Mentor not assigned"))

# ---------------------------------------------------------------- F. onboarding
new_start = (today + dt.timedelta(days=14)).isoformat()
r = hr.post(f"{BASE}/internships/{M}/action", json={"action": "change_start", "start_date": new_start, "reason": "Office move"})
check("F: company changes the start date before the start", r.status_code == 200, r.text)
check("F: end date shifted by the same amount", sql(f"SELECT end_date FROM internships WHERE id={M}") == (dt.date.fromisoformat(end) + dt.timedelta(days=4)).isoformat())
check("F: intern must acknowledge", sql(f"SELECT start_change_pending FROM internships WHERE id={M}") == "1")
check("F: intern acknowledges", stu2.post(f"{BASE}/internships/{M}/start-date/ack").status_code == 200 and sql(f"SELECT start_change_pending FROM internships WHERE id={M}") == "0")
r = stu2.post(f"{BASE}/internships/{M}/requests", json={"type": "cancellation", "reason": "I got a scholarship abroad"})
check("F: intern asks to cancel before the start", r.status_code == 200, r.text)
req = int(r.json()["id"])
check("F: HR cannot decide a cancellation", hr.post(f"{BASE}/requests/{req}/decide", json={"decision": "approve"}).status_code == 403)
r = admin.post(f"{BASE}/requests/{req}/decide", json={"decision": "approve", "reason": "OK"})
check("F: admin approves the cancellation", r.status_code == 200, r.text)
check("F: placement cancelled", sql(f"SELECT status FROM internships WHERE id={M}") == "cancelled")

# new placement to walk through onboarding -> active -> termination
r = admin.post(BASE + "/admin/placements", json={"student_id": STU2, "company_id": TECH, "title": "QA Intern", "start_date": start, "end_date": end, "verification": "Letter"})
M2 = r.json()["id"]
r = hr.post(f"{BASE}/company/internships/{M2}/mentor", json={"staff_id": DILAN, "override_capacity": True, "reason": "Test"})
check("F: mentor assigned -> onboarding", r.status_code == 200 and sql(f"SELECT status FROM internships WHERE id={M2}") == "onboarding", r.text)
stu2.get(f"{BASE}/internships/{M2}/onboarding")
sql(f"UPDATE internships SET start_date = CURDATE() WHERE id={M2}")
jobs()
check("F: cannot become Active without the required documents", sql(f"SELECT status FROM internships WHERE id={M2}") == "onboarding")
check("F: intern told to upload documents", notified("student2@internfinder.local", "Upload your documents"))
sql(f"UPDATE onboarding_items SET done_at = UTC_TIMESTAMP() WHERE internship_id={M2} AND kind='upload'")
jobs()
check("F: documents uploaded -> Active on the start date", sql(f"SELECT status FROM internships WHERE id={M2}") == "active")
check("F: intern confirms the start", stu2.post(f"{BASE}/internships/{M2}/confirm-start").status_code == 200 and sql(f"SELECT start_confirmed_at IS NOT NULL FROM internships WHERE id={M2}") == "1")

sql(f"UPDATE internships SET start_confirmed_at = NULL, start_notice = 0 WHERE id={A}")
jobs()
check("F: start not confirmed by day 1 -> HR and mentor told", sql(f"SELECT start_notice FROM internships WHERE id={A}") == "1" and notified("hr@techlabs.local", "has not confirmed"))
jobs()
check("F: after 3 days flagged At Risk", sql(f"SELECT start_notice FROM internships WHERE id={A}") == "2")
ov = intern.get(f"{BASE}/internships/{A}").json()
check("F: risk reason shows the unconfirmed start", "Start not confirmed by the intern" in ov["internship"]["metrics"]["risk_reasons"], ov["internship"]["metrics"]["risk_reasons"])
intern.post(f"{BASE}/internships/{A}/confirm-start")

# ---------------------------------------------------------------- G. during the internship
r = hr.post(f"{BASE}/internships/{M2}/action", json={"action": "terminate", "reason": "Repeated unexplained absences"})
check("G: company terminates with a reason", r.status_code == 200, r.text)
case = sql(f"SELECT CONCAT(handler,'/',category,'/',status) FROM cases WHERE internship_id={M2} AND category='termination_review'")
check("G: termination goes to the admin for review", case == "admin/termination_review/open", case)
check("G: review due in 3 working days", sql(f"SELECT respond_by > CURDATE() FROM cases WHERE internship_id={M2} AND category='termination_review'") == "1")

sql(f"DELETE FROM daily_logs WHERE internship_id={A} AND log_date = CURDATE()")
sql(f"UPDATE internships SET log_reminded_on = NULL WHERE id={A}")
admin.put(BASE + "/admin/settings", json={"log_reminder_time": "00:00"})
jobs()
check("G: evening reminder when today's log is missing", sql(f"SELECT log_reminded_on IS NOT NULL FROM internships WHERE id={A}") == "1")
admin.put(BASE + "/admin/settings", json={"log_reminder_time": "20:00"})

log = sql(f"SELECT id FROM daily_logs WHERE internship_id={A} ORDER BY log_date DESC LIMIT 1")
sql(f"UPDATE daily_logs SET status='submitted', submitted_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 3 DAY), review_reminded = 0 WHERE id={log}")
jobs()
check("G: mentor reminded about reviews waiting 48 hours", sql(f"SELECT review_reminded FROM daily_logs WHERE id={log}") == "1" and notified("sachini@techlabs.local", "Reviews overdue"))
check("G: HR dashboard counts overdue reviews", hr.get(BASE + "/company/dashboard").json()["reviews_overdue"] >= 1)

# ---------------------------------------------------------------- H. evaluation reminders
mid = intern.get(f"{BASE}/internships/{A}").json()["internship"]["windows"]["mid"]
sql(f"UPDATE evaluations SET status='draft' WHERE internship_id={A} AND type='mentor_mid'")
sql(f"UPDATE internships SET mid_eval_reminders = 0 WHERE id={A}")
jobs()
age = (today - dt.date.fromisoformat(mid["opens"])).days
expect = 3 if age >= 14 else 2 if age >= 7 else 1 if age >= 3 else 0
check(f"H: mentor reminded about the overdue mid-term evaluation (opened {age} days ago)", sql(f"SELECT mid_eval_reminders FROM internships WHERE id={A}") == str(expect))

# ---------------------------------------------------------------- G. interruption + carry-over
r = admin.post(f"{BASE}/internships/{A}/action", json={"action": "interrupt", "reason": "Company stopped responding"})
check("G: admin interrupts the placement", r.status_code == 200, r.text)
carried = float(sql(f"SELECT carried_days FROM internships WHERE id={A}"))
check("G: completed days recorded for carry-over", sql(f"SELECT CONCAT(status,'/',interrupted) FROM internships WHERE id={A}") == "terminated/1" and carried > 0, carried)
check("G: HR cannot interrupt", hr.post(f"{BASE}/internships/{M2}/action", json={"action": "interrupt", "reason": "x"}).status_code in (403, 409))
r = admin.post(BASE + "/admin/placements", json={"student_id": NETHMI, "company_id": TECH, "title": "Backend Intern (continued)", "start_date": start, "end_date": end,
                                                "verification": "New company confirmed", "carry_from": A})
check("G: student reassigned with days carried over", r.status_code == 200 and float(sql(f"SELECT carried_days FROM internships WHERE id={r.json()['id']}")) == carried, r.text)

# ---------------------------------------------------------------- J. bulk import
csv = "name,email,university\nKamal Perera,kamal@uni.test,UoM\n,bad,UoM\nKamal Again,kamal@uni.test,UoM\nNethmi,intern@internfinder.local,UoM\n"
r = admin.post(BASE + "/admin/users/import", json={"csv": csv})
rep = r.json()
check("J: import preview reports row-by-row errors", r.status_code == 200 and rep["valid"] == 1 and rep["invalid"] == 3, rep)
check("J: preview creates nothing", sql("SELECT COUNT(*) FROM users WHERE email='kamal@uni.test'") == "0")
r = admin.post(BASE + "/admin/users/import", json={"csv": csv, "commit": True})
check("J: confirm imports only the valid rows", r.status_code == 200 and r.json()["created"] == 1 and sql("SELECT COUNT(*) FROM users WHERE email='kamal@uni.test'") == "1", r.text)

# ---------------------------------------------------------------- J. unauthorised access
before = int(sql("SELECT COUNT(*) FROM audit_logs WHERE action='access_denied'"))
check("J: student on an admin URL -> 403", stu.get(BASE + "/admin/users").status_code == 403)
check("J: other student's internship -> 404", stu.get(f"{BASE}/internships/{M2}").status_code == 404)
check("J: both denials written to the audit log", int(sql("SELECT COUNT(*) FROM audit_logs WHERE action='access_denied'")) >= before + 2)

failed = [n for n, ok in results if not ok]
print(f"\n{len(results) - len(failed)}/{len(results)} passed")
sys.exit(1 if failed else 0)
