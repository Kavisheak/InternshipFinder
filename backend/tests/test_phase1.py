"""Phase 1 API scenarios. Run through tests/run_all.py (it creates a throwaway database and server)."""
import os, datetime as dt, subprocess, sys, requests

BASE = os.environ.get("IF_API", "http://127.0.0.1:8099/api")
DB = os.environ.get("IF_DB", "internfinder_test")
MYSQL = os.environ.get("IF_MYSQL", "C:/xampp/mysql/bin/mysql.exe")
BACKEND = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
PW = "Password123"
H = {"X-Requested-With": "XMLHttpRequest"}
results = []


def check(name, cond, extra=""):
    results.append((name, bool(cond)))
    print(("PASS " if cond else "FAIL ") + name + ("" if cond else f"  -> {extra}"))


def sql(q):
    out = subprocess.run([MYSQL, "-uroot", "-N", DB, "-e", q], capture_output=True, text=True)
    return out.stdout.strip()


def session(email=None):
    s = requests.Session()
    s.headers.update(H)
    if email:
        r = s.post(BASE + "/auth/login", json={"email": email, "password": PW})
        assert r.status_code == 200, r.text
    return s


def iso_in(days=0, hours=0):
    return (dt.datetime.now(dt.timezone.utc) + dt.timedelta(days=days, hours=hours)).strftime("%Y-%m-%dT%H:%M:00Z")


# --- security basics
r = requests.post(BASE + "/auth/login", json={"email": "x", "password": "y"})
check("POST without X-Requested-With is rejected", r.status_code == 400, r.text)
anon = session()
check("anonymous blocked from student API", anon.get(BASE + "/student/dashboard").status_code == 401)

stu = session("student@internfinder.local")
check("student blocked from admin API", stu.get(BASE + "/admin/users").status_code == 403)
me = stu.get(BASE + "/auth/me").json()["user"]
check("me returns completeness", me["student"]["completeness"] >= 80, me)

# --- browse & apply rules
posts = stu.get(BASE + "/student/postings").json()["postings"]
check("browse lists 3 published postings (draft hidden)", len(posts) == 3, [p["title"] for p in posts])
fe = next(p for p in posts if p["title"].startswith("Frontend"))
be = next(p for p in posts if p["title"].startswith("Backend"))
qa = next(p for p in posts if p["title"].startswith("QA"))
d = stu.get(BASE + f"/student/postings/{fe['id']}").json()
check("posting detail says can_apply", d["can_apply"], d)

stu2 = session("student2@internfinder.local")
r = stu2.post(BASE + f"/student/postings/{fe['id']}/apply", json={"answers": ["x"]})
check("incomplete profile cannot apply", r.status_code == 409 and "profile" in r.json()["message"].lower(), r.text)

r = stu.post(BASE + f"/student/postings/{fe['id']}/apply", json={"cover_letter": "Hi"})
check("screening answers required", r.status_code == 422, r.text)
r = stu.post(BASE + f"/student/postings/{fe['id']}/apply", json={"cover_letter": "Hi", "answers": ["https://github.com/x/y"]})
check("apply succeeds", r.status_code == 200, r.text)
app1 = r.json()["application_id"]
r = stu.post(BASE + f"/student/postings/{fe['id']}/apply", json={"answers": ["again"]})
check("duplicate apply blocked", r.status_code == 409, r.text)
app2 = stu.post(BASE + f"/student/postings/{be['id']}/apply", json={}).json()["application_id"]
app3 = stu.post(BASE + f"/student/postings/{qa['id']}/apply", json={}).json()["application_id"]
check("bookmark toggles", stu.post(BASE + f"/student/postings/{qa['id']}/bookmark").json()["saved"] is True)

# --- company pipeline
co = session("hr@techlabs.local")
apps = co.get(BASE + "/company/applications").json()["applications"]
check("company sees 3 applications from the test student", len([a for a in apps if a["email"] == "student@internfinder.local"]) == 3, apps)
d = co.get(BASE + f"/company/applications/{app1}").json()
check("opening application moves to under_review", d["application"]["status"] == "under_review", d["application"]["status"])
check("student CV visible to company", co.get(BASE + f"/files/{d['application']['cv_file_id']}").status_code == 200)
r = co.post(BASE + f"/company/applications/{app1}/status", json={"status": "selected"})
check("illegal jump under_review -> selected blocked", r.status_code == 409, r.text)
r = co.post(BASE + f"/company/applications/{app1}/status", json={"status": "shortlisted"})
check("shortlist", r.status_code == 200, r.text)
r = co.post(BASE + f"/company/applications/{app3}/status", json={"status": "rejected"})
check("reject needs reason", r.status_code == 422, r.text)

co.get(BASE + f"/company/applications/{app2}")
co.post(BASE + f"/company/applications/{app2}/status", json={"status": "shortlisted"})

staff = co.get(BASE + "/company/staff").json()["staff"]
dilan = next(s for s in staff if s["name"].startswith("Dilan"))
sachini = next(s for s in staff if s["name"].startswith("Sachini"))
slot = iso_in(days=3)
r = co.post(BASE + "/company/interviews", json={"application_id": app1, "scheduled_at": slot, "duration_minutes": 45, "mode": "online",
                                                "meeting_link": "https://meet.example.com/abc", "panel": [dilan["id"]]})
check("schedule interview", r.status_code == 200, r.text)
iv1 = r.json()["id"]
r = co.post(BASE + "/company/interviews", json={"application_id": app2, "scheduled_at": slot, "duration_minutes": 30, "mode": "phone", "panel": []})
check("student double-booking blocked", r.status_code == 409, r.text)
r = co.post(BASE + "/company/interviews", json={"application_id": app2, "scheduled_at": iso_in(days=3, hours=0.25), "duration_minutes": 30, "mode": "phone", "panel": [dilan["id"]]})
check("panel double-booking blocked", r.status_code == 409, r.text)

# --- student interview actions
r = stu.post(BASE + f"/student/interviews/{iv1}/confirm")
check("student confirms interview", r.status_code == 200, r.text)
r = stu.post(BASE + f"/student/interviews/{iv1}/reschedule", json={"reason": "Exam", "slots": [iso_in(days=4)]})
check("student requests reschedule", r.status_code == 200, r.text)
r = stu.post(BASE + f"/student/interviews/{iv1}/reschedule", json={"reason": "Again", "slots": [iso_in(days=5)]})
check("second reschedule request blocked", r.status_code == 409, r.text)
r = co.post(BASE + f"/company/interviews/{iv1}/reschedule", json={"scheduled_at": iso_in(days=4), "duration_minutes": 45})
check("company accepts reschedule", r.status_code == 200, r.text)
r = co.post(BASE + f"/company/interviews/{iv1}/outcome", json={"result": "pass"})
check("outcome blocked before interview time", r.status_code == 409, r.text)
sql(f"UPDATE interviews SET scheduled_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR) WHERE id = {iv1}")
r = co.post(BASE + f"/company/interviews/{iv1}/outcome", json={"result": "pass", "score": 8, "notes": "Strong"})
check("record interview outcome", r.status_code == 200, r.text)
r = co.post(BASE + f"/company/applications/{app1}/status", json={"status": "selected"})
check("select candidate", r.status_code == 200 and r.json()["status"] == "selected", r.text)

# --- offer
start = (dt.date.today() + dt.timedelta(days=30)).isoformat()
end = (dt.date.today() + dt.timedelta(days=120)).isoformat()
r = co.post(BASE + "/company/offers", json={"application_id": app1, "start_date": start, "end_date": end, "stipend_amount": 40000,
                                           "reporting_person": "Dilan", "location": "Colombo", "terms": "Standard terms"})
check("issue offer", r.status_code == 200, r.text)
offer = r.json()["id"]
r = stu.post(BASE + f"/student/applications/{app1}/withdraw", json={})
check("withdraw blocked once offer issued", r.status_code == 409, r.text)
prev = stu.get(BASE + f"/student/offers/{offer}/accept-preview").json()["will_close"]
check("accept preview lists 2 other applications", len(prev) == 2, prev)
r = stu.post(BASE + f"/student/offers/{offer}/accept", json={})
check("accept requires agreement", r.status_code == 422, r.text)
r = stu.post(BASE + f"/student/offers/{offer}/accept", json={"agree": True})
check("accept offer", r.status_code == 200, r.text)
st = {a["id"]: a["status"] for a in stu.get(BASE + "/student/applications").json()["applications"]}
check("other applications auto-closed", st[app2] == "auto_closed" and st[app3] == "auto_closed", st)
check("other interviews cancelled", sql(f"SELECT COUNT(*) FROM interviews WHERE application_id={app2} AND status='scheduled'") == "0")
r = stu.post(BASE + f"/student/postings/{be['id']}/apply", json={})
check("cannot apply with live internship", r.status_code == 409, r.text)
i = stu.get(BASE + "/student/internship").json()["internship"]
check("internship awaiting mentor", i and i["status"] == "awaiting_mentor", i)

# --- mentor allocation
ints = co.get(BASE + "/company/internships").json()["internships"]
iid = ints[0]["id"]
sug = co.get(BASE + f"/company/internships/{iid}/suggestions").json()["suggestions"]
check("top suggestion is Dilan (same dept + React)", sug[0]["name"].startswith("Dilan"), [(s["name"], s["score"]) for s in sug])
tharindu = next(s for s in sug if s["name"].startswith("Tharindu"))
check("on-leave mentor warned", any("leave" in w.lower() for w in tharindu["warnings"]), tharindu)
sql(f"UPDATE staff SET max_interns = 0 WHERE id = {sachini['id']}")
r = co.post(BASE + f"/company/internships/{iid}/mentor", json={"staff_id": sachini["id"]})
check("capacity enforced", r.status_code == 409, r.text)
r = co.post(BASE + f"/company/internships/{iid}/mentor", json={"staff_id": sachini["id"], "override_capacity": True})
check("override needs reason", r.status_code == 422, r.text)
sql(f"UPDATE staff SET max_interns = 2 WHERE id = {sachini['id']}")
r = co.post(BASE + f"/company/internships/{iid}/mentor", json={"staff_id": dilan["id"], "backup_staff_id": sachini["id"]})
check("assign mentor", r.status_code == 200, r.text)
i = stu.get(BASE + "/student/internship").json()["internship"]
check("internship onboarding with mentor", i["status"] == "onboarding" and i["mentor"]["name"].startswith("Dilan"), i)
r = co.post(BASE + f"/company/internships/{iid}/mentor", json={"staff_id": sachini["id"]})
check("mentor change needs reason", r.status_code == 422, r.text)
n = stu.get(BASE + "/notifications").json()
check("student got notifications", n["unread"] >= 5, n["unread"])

# --- new student: register, profile, CV upload, apply, withdraw
s3 = session()
r = s3.post(BASE + "/auth/register", json={"role": "student", "name": "Test Three", "email": "three@test.local", "password": "abc"})
check("weak password rejected", r.status_code == 422, r.text)
r = s3.post(BASE + "/auth/register", json={"role": "student", "name": "Test Three", "email": "three@test.local", "password": "Password123"})
check("student registers", r.status_code == 200, r.text)
r = s3.put(BASE + "/student/profile", json={"first_name": "Test", "last_name": "Three", "university": "UWU", "degree": "BSc IT",
                                             "skills": ["Testing", "Python"], "year_of_study": 3, "gpa": 3.1, "phone": "0771234567", "bio": "Hi"})
check("profile saves", r.status_code == 200, r.text)
r = s3.post(BASE + "/student/profile/cv", files={"file": ("cv.txt", b"hello", "text/plain")})
check("non-PDF CV rejected", r.status_code == 422, r.text)
pdf = open(os.path.join(BACKEND, "storage", "uploads", "seed", "demo-cv.pdf"), "rb").read()
r = s3.post(BASE + "/student/profile/cv", files={"file": ("cv.pdf", pdf, "application/pdf")})
check("PDF CV uploads", r.status_code == 200 and r.json()["profile"]["completeness"]["percent"] >= 80, r.text)
cvid = r.json()["profile"]["cv_file_id"]
check("other student cannot read CV", stu.get(BASE + f"/files/{cvid}").status_code == 403)
r = s3.post(BASE + f"/student/postings/{qa['id']}/apply", json={})
check("new student applies", r.status_code == 200, r.text)
a4 = r.json()["application_id"]
r = s3.post(BASE + f"/student/applications/{a4}/withdraw", json={"reason": "Changed plans"})
check("withdraw", r.status_code == 200, r.text)

# --- company registration + admin verification
c2 = session()
r = c2.post(BASE + "/auth/register", json={"role": "company", "name": "HR Person", "email": "hr@new.local", "password": "Password123",
                                          "company_name": "NewCo", "registration_no": "PV-00123"})
check("duplicate registration number blocked", r.status_code == 422, r.text)
r = c2.post(BASE + "/auth/register", json={"role": "company", "name": "HR Person", "email": "hr@new.local", "password": "Password123",
                                          "company_name": "NewCo", "registration_no": "PV-999"})
check("company registers (pending)", r.status_code == 200 and r.json()["user"]["company"]["status"] == "pending", r.text)
r = c2.post(BASE + "/company/postings", json={"title": "X", "description": "Y", "required_skills": ["A"], "deadline": (dt.date.today() + dt.timedelta(days=5)).isoformat()})
check("pending company can save a draft", r.status_code == 200, r.text)
pid = r.json()["id"]
r = c2.post(BASE + f"/company/postings/{pid}/action", json={"action": "submit"})
check("pending company cannot publish", r.status_code == 403, r.text)

adm = session("admin@internfinder.local")
comps = adm.get(BASE + "/admin/companies").json()["companies"]
newco = next(c for c in comps if c["name"] == "NewCo")
r = adm.post(BASE + f"/admin/companies/{newco['id']}/status", json={"status": "rejected"})
check("reject company needs reason", r.status_code == 422, r.text)
r = adm.post(BASE + f"/admin/companies/{newco['id']}/status", json={"status": "verified"})
check("admin verifies company", r.status_code == 200, r.text)
r = c2.post(BASE + f"/company/postings/{pid}/action", json={"action": "submit"})
check("verified company publishes", r.status_code == 200 and r.json()["status"] == "published", r.text)
tl = next(c for c in comps if c["name"].startswith("TechLabs"))
r = adm.post(BASE + f"/admin/companies/{tl['id']}/status", json={"status": "suspended", "reason": "Test"})
check("suspend company", r.status_code == 200, r.text)
check("suspended company postings hidden", all(not p["company_name"].startswith("TechLabs") for p in s3.get(BASE + "/student/postings").json()["postings"]))
r = adm.post(BASE + f"/admin/companies/{tl['id']}/status", json={"status": "verified"})
check("reinstate company", r.status_code == 200, r.text)

audit = adm.get(BASE + "/admin/audit?per_page=5&q=offer").json()
check("audit log paginates + searches", audit["total"] >= 2 and len(audit["rows"]) <= 5, audit.get("total"))
s = adm.get(BASE + "/admin/settings").json()
check("settings list", len(s["settings"]) >= 10)
r = adm.put(BASE + "/admin/settings", json={"max_active_applications": 5})
check("settings save", r.status_code == 200, r.text)

# --- lockout
bad = session()
codes = [bad.post(BASE + "/auth/login", json={"email": "student2@internfinder.local", "password": "wrong"}).status_code for _ in range(6)]
check("lockout after 5 failures", codes[:5] == [401] * 5 and codes[5] == 423, codes)

# --- logout
stu.post(BASE + "/auth/logout")
check("logout ends session", stu.get(BASE + "/auth/me").json()["user"] is None)

failed = [n for n, ok in results if not ok]
print(f"\n{len(results) - len(failed)}/{len(results)} passed")
sys.exit(1 if failed else 0)
