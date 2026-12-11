"""Phase 2 API scenarios. Run through tests/run_all.py (it creates a throwaway database and server)."""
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
    print(("PASS " if cond else "FAIL ") + name + ("" if cond else f"  -> {str(extra)[:400]}"))


def sql(q):
    return subprocess.run([MYSQL, "-uroot", "-N", DB, "-e", q], capture_output=True, text=True).stdout.strip()


def session(email=None):
    s = requests.Session()
    s.headers.update(H)
    if email:
        r = s.post(BASE + "/auth/login", json={"email": email, "password": PW})
        assert r.status_code == 200, (email, r.text)
    return s


A = int(sql("SELECT i.id FROM internships i JOIN users u ON u.id=i.student_id WHERE u.email='intern@internfinder.local'"))
B = int(sql("SELECT i.id FROM internships i JOIN users u ON u.id=i.student_id WHERE u.email='intern2@internfinder.local'"))
intern = session("intern@internfinder.local")
intern2 = session("intern2@internfinder.local")
sachini = session("sachini@techlabs.local")
dilan = session("dilan@techlabs.local")
hr = session("hr@techlabs.local")
admin = session("admin@internfinder.local")
other = session("student@internfinder.local")

# ---------------- access control
me = sachini.get(BASE + "/auth/me").json()["user"]
check("mentor /auth/me has mentor block", me.get("role") == "mentor" and me.get("mentor", {}).get("company_name") == "TechLabs Lanka", me)
check("intern sees own internship", intern.get(f"{BASE}/internships/{A}").status_code == 200)
check("other student gets 404 on someone's internship", other.get(f"{BASE}/internships/{A}").status_code == 404)
check("other mentor (Dilan) gets 404 on Sachini's intern", dilan.get(f"{BASE}/internships/{A}").status_code == 404)
check("student blocked from mentor API", intern.get(BASE + "/mentor/dashboard").status_code == 403)
ov = sachini.get(f"{BASE}/internships/{A}").json()["internship"]
check("overview has metrics + windows", "attendance_percent" in ov["metrics"] and ov["windows"]["mid"]["open"], ov.get("windows"))
check("overview viewer is mentor", ov["viewer"] == "mentor")

# ---------------- mentor dashboard / planner
dash = sachini.get(BASE + "/mentor/dashboard").json()
check("mentor dashboard lists intern", len(dash["interns"]) == 1 and dash["interns"][0]["id"] == A, dash)
check("mentor dashboard shows mid evaluation due", any(e["type"] == "mid" for e in dash["evaluations_due"]), dash["evaluations_due"])
check("mentor queue has submitted tasks/logs", dash["queue"]["logs_to_review"] >= 1, dash["queue"])
pl = sachini.get(BASE + "/mentor/planner").json()
check("planner returns week", len(pl["interns"]) == 1 and pl["from"] <= pl["to"], pl)

# ---------------- tasks
today = ov["today"]["date"]
nxt = sachini.get(f"{BASE}/internships/{A}").json()
# find a working day in the future
d0 = dt.date.fromisoformat(today)
future = []
x = d0
hol = sql(f"SELECT holiday_date FROM company_holidays").split()
while len(future) < 14:
    x += dt.timedelta(days=1)
    if x.weekday() < 5 and x.isoformat() not in hol:
        future.append(x.isoformat())
sat = d0 + dt.timedelta(days=(5 - d0.weekday()) % 7 or 7)
r = sachini.post(BASE + "/mentor/tasks", json={"internship_ids": [A], "title": "Weekend task", "scheduled_date": sat.isoformat(), "due_date": sat.isoformat()})
check("task on a Saturday rejected with next working day", r.status_code == 422 and r.json().get("next_working_day"), r.text)
r = sachini.post(BASE + "/mentor/tasks", json={"internship_ids": [A], "title": "E2E task", "description": "Do it", "category": "development",
                                                 "priority": "high", "scheduled_date": future[0], "due_date": future[1], "est_hours": 4, "submission_type": "link"})
check("mentor creates task", r.status_code == 200 and r.json()["created"] == 1, r.text)
r = sachini.post(BASE + "/mentor/tasks", json={"internship_ids": [A], "title": "Daily standup notes", "category": "meeting", "scheduled_date": future[0],
                                                 "due_date": future[0], "est_hours": 1, "repeat": "daily", "repeat_until": future[4]})
check("repeating task creates several, skipping non-working days", r.status_code == 200 and r.json()["created"] == 5, r.text)
r = sachini.post(BASE + "/mentor/tasks", json={"internship_ids": [A], "title": "Overload", "scheduled_date": future[0], "due_date": future[0], "est_hours": 8})
check("overload warning on > 8h day", r.status_code == 200 and r.json()["warnings"], r.text)
tasks = intern.get(f"{BASE}/internships/{A}/tasks").json()["tasks"]
t = next(t for t in tasks if t["title"] == "E2E task")
check("intern cannot review own task", intern.post(f"{BASE}/tasks/{t['id']}/review", json={"decision": "approve", "rating": 5}).status_code == 403)
check("intern starts task", intern.post(f"{BASE}/tasks/{t['id']}/start").status_code == 200)
r = intern.post(f"{BASE}/tasks/{t['id']}/submit", json={})
check("submit without required link rejected", r.status_code == 422, r.text)
check("intern flags blocked", intern.post(f"{BASE}/tasks/{t['id']}/block", json={"blocked": True, "reason": "Need DB access"}).status_code == 200)
r = intern.post(f"{BASE}/tasks/{t['id']}/submit", json={"link": "https://github.com/demo/pr/1"})
check("intern submits task", r.status_code == 200, r.text)
r = sachini.post(f"{BASE}/tasks/{t['id']}/review", json={"decision": "revise"})
check("revise needs comment", r.status_code == 422)
r = sachini.post(f"{BASE}/tasks/{t['id']}/review", json={"decision": "revise", "comment": "Add tests"})
check("mentor requests revision", r.status_code == 200, r.text)
intern.post(f"{BASE}/tasks/{t['id']}/submit", json={"link": "https://github.com/demo/pr/2"})
r = sachini.post(f"{BASE}/tasks/{t['id']}/review", json={"decision": "approve", "rating": 5, "comment": "Great"})
check("mentor approves after revision", r.status_code == 200, r.text)
td = intern.get(f"{BASE}/tasks/{t['id']}").json()["task"]
check("task history + revision count", td["revision_count"] == 1 and len(td["history"]) >= 5 and td["status"] == "approved", td)
r = sachini.post(f"{BASE}/tasks/{t['id']}/cancel", json={"reason": "x"})
check("approved task cannot be cancelled", r.status_code == 409, r.text)

# ---------------- attendance
r = intern.post(f"{BASE}/internships/{A}/checkin", json={"note": "Working on API"})
wd = d0.weekday() < 5 and today not in hol
if wd:
    check("intern checks in on a working day", r.status_code == 200, r.text)
    check("double check-in rejected", intern.post(f"{BASE}/internships/{A}/checkin", json={}).status_code == 409)
    check("check out", intern.post(f"{BASE}/internships/{A}/checkout").status_code == 200)
else:
    check("check-in rejected on weekend/holiday", r.status_code == 422, r.text)
att = sachini.get(f"{BASE}/internships/{A}/attendance").json()
absent = [d for d in att["days"] if d["status"] == "absent"]
check("attendance lists absent days", len(absent) >= 1, att["summary"])
r = sachini.post(f"{BASE}/internships/{A}/attendance/correct", json={"date": absent[0]["date"], "status": "present", "reason": "Was at client site"})
check("mentor corrects recent attendance", r.status_code == 200 or "HR" in r.text, r.text)
old = att["days"][-1]["date"]
r = sachini.post(f"{BASE}/internships/{A}/attendance/correct", json={"date": old, "status": "present", "reason": "x"})
check("mentor cannot correct > 14 days back", r.status_code == 403, r.text)
check("HR can correct old date", hr.post(f"{BASE}/internships/{A}/attendance/correct", json={"date": old, "status": "late", "reason": "Fix"}).status_code == 200)

# ---------------- leave
lv = intern.get(f"{BASE}/internships/{A}/leave").json()
check("leave balance present", lv["balance"]["allowance"] >= 1, lv["balance"])
pending = next(l for l in lv["requests"] if l["status"] == "pending")
r = sachini.post(f"{BASE}/leave/{pending['id']}/decide", json={"decision": "approve"})
check("mentor approves 1-day leave", r.status_code == 200, r.text)
r = intern.post(f"{BASE}/internships/{A}/leave", data={"type": "personal", "from_date": future[7], "to_date": future[9], "reason": "Family trip"})
check("3-day leave goes to HR (escalated)", r.status_code == 200 and "HR" in r.json()["message"], r.text)
esc = next(l for l in intern.get(f"{BASE}/internships/{A}/leave").json()["requests"] if l["status"] == "escalated")
check("mentor cannot decide escalated leave", sachini.post(f"{BASE}/leave/{esc['id']}/decide", json={"decision": "approve"}).status_code == 403)
ap = hr.get(BASE + "/company/approvals").json()
check("HR approvals queue has escalated leave", any(l["id"] == esc["id"] for l in ap["leave"]), ap)
r = hr.post(f"{BASE}/leave/{esc['id']}/decide", json={"decision": "reject"})
check("reject needs reason", r.status_code == 422)
r = hr.post(f"{BASE}/leave/{esc['id']}/decide", json={"decision": "reject", "reason": "Project deadline"})
check("HR rejects escalated leave", r.status_code == 200, r.text)
r = intern.post(f"{BASE}/internships/{A}/leave", data={"type": "sick", "from_date": future[11], "to_date": future[13], "reason": "Flu"})
check("future-dated multi-day sick leave without certificate rejected", r.status_code == 422, r.text)
r = intern.post(f"{BASE}/internships/{A}/leave", data={"type": "personal", "from_date": "2020-01-01", "to_date": "2020-01-01", "reason": "x"})
check("leave outside internship rejected", r.status_code == 422)

# ---------------- daily logs
logs = intern.get(f"{BASE}/internships/{A}/logs").json()
missed = [d for d in logs["days"] if d["state"] == "missed"]
check("logs list shows missed days", len(missed) >= 1, [d["state"] for d in logs["days"]][:10])
r = intern.put(f"{BASE}/internships/{A}/logs/{missed[0]['date']}", json={"summary": "late", "entries": [{"description": "x", "hours": 2}], "submit": True})
check("cannot submit log past deadline", r.status_code == 409, r.text)
editable = [d for d in logs["days"] if d["can_edit"]]
if editable:
    dd = editable[0]["date"]
    r = intern.put(f"{BASE}/internships/{A}/logs/{dd}", json={"summary": "", "entries": [{"description": "Draft", "hours": 3}]})
    check("save log draft", r.status_code == 200, r.text)
    check("mentor cannot see draft", sachini.get(f"{BASE}/internships/{A}/logs/{dd}").json()["log"] is None)
    r = intern.put(f"{BASE}/internships/{A}/logs/{dd}", json={"summary": "Did things", "entries": [{"description": "A", "hours": 20}, {"description": "B", "hours": 6}], "submit": True})
    check("log over 24h rejected", r.status_code == 422, r.text)
    r = intern.put(f"{BASE}/internships/{A}/logs/{dd}", json={"summary": "Did things", "entries": [{"description": "A", "hours": 7}], "submit": True})
    check("submit log", r.status_code == 200, r.text)
rv = sachini.get(BASE + "/mentor/reviews").json()
check("review queue lists logs", len(rv["logs"]) >= 1, rv)
lid = rv["logs"][0]["id"]
check("return log needs comment", sachini.post(f"{BASE}/logs/{lid}/review", json={"decision": "return"}).status_code == 422)
check("mentor returns log", sachini.post(f"{BASE}/logs/{lid}/review", json={"decision": "return", "comment": "Add detail"}).status_code == 200)
ids = [l["id"] for l in sachini.get(BASE + "/mentor/reviews").json()["logs"]]
r = sachini.post(BASE + "/mentor/logs/bulk-approve", json={"ids": ids})
check("bulk approve logs", r.status_code == 200, r.text)

# ---------------- feedback
r = sachini.post(f"{BASE}/internships/{A}/feedback", json={"kind": "note", "notes": "Private: watch punctuality"})
check("mentor private note", r.status_code == 200, r.text)
fb = intern.get(f"{BASE}/internships/{A}/feedback").json()["notes"]
check("intern does not see private notes", all(n["kind"] != "note" for n in fb) and len(fb) >= 1, fb)

# ---------------- evaluations
ev = sachini.get(f"{BASE}/internships/{A}/evaluations").json()
crit = ev["criteria"]
check("8 criteria", len(crit) == 8, crit)
r = sachini.put(f"{BASE}/internships/{A}/evaluations/mentor_mid", json={"scores": [{"criterion": c, "score": 4} for c in crit], "submit": True, "recommendation": "pass"})
check("mentor evaluation needs comments per criterion", r.status_code == 422, r.text)
r = sachini.put(f"{BASE}/internships/{A}/evaluations/mentor_mid", json={"scores": [{"criterion": c, "score": 4, "comment": "ok"} for c in crit], "recommendation": "pass", "overall_comment": "Good", "submit": True})
check("mentor submits mid evaluation", r.status_code == 200, r.text)
check("intern cannot see unapproved mentor eval", "mentor_mid" not in intern.get(f"{BASE}/internships/{A}/evaluations").json()["evaluations"])
r = sachini.put(f"{BASE}/internships/{A}/evaluations/mentor_final", json={"scores": [], "submit": False})
check("final evaluation window closed mid-way", r.status_code == 409, r.text)
eid = int(sql(f"SELECT id FROM evaluations WHERE internship_id={A} AND type='mentor_mid'"))
check("HR returns eval needs comment", hr.post(f"{BASE}/evaluations/{eid}/decide", json={"decision": "return"}).status_code == 422)
check("HR approves eval", hr.post(f"{BASE}/evaluations/{eid}/decide", json={"decision": "approve"}).status_code == 200)
check("intern sees approved mentor eval", "mentor_mid" in intern.get(f"{BASE}/internships/{A}/evaluations").json()["evaluations"])
r = intern.put(f"{BASE}/internships/{A}/evaluations/self_mid", json={"scores": [{"criterion": c, "score": 3} for c in crit], "submit": True})
check("intern submits self-assessment", r.status_code == 200, r.text)
check("submitted eval is locked", sachini.put(f"{BASE}/internships/{A}/evaluations/mentor_mid", json={"scores": []}).status_code == 409)

# ---------------- report window closed
r = intern.post(f"{BASE}/internships/{A}/report", files={"file": ("r.pdf", b"%PDF-1.4 test", "application/pdf")})
check("final report rejected before window", r.status_code == 409, r.text)

# ---------------- requests
r = intern.post(f"{BASE}/internships/{A}/requests", json={"type": "document", "document_type": "stipend_letter", "reason": "Bank needs it"})
check("intern document request", r.status_code == 200, r.text)
r = sachini.post(f"{BASE}/internships/{A}/requests", json={"type": "recommend_extension", "proposed_date": "2099-01-01", "reason": "Needs more time"})
check("mentor recommends extension", r.status_code == 200, r.text)
reqs = hr.get(f"{BASE}/internships/{A}/requests").json()["requests"]
doc = next(x for x in reqs if x["type"] == "document")
check("HR approves document request", hr.post(f"{BASE}/requests/{doc['id']}/decide", json={"decision": "approve"}).status_code == 200)
ext = next(x for x in reqs if x["type"] == "recommend_extension")
check("HR rejects recommendation with reason", hr.post(f"{BASE}/requests/{ext['id']}/decide", json={"decision": "reject", "reason": "Not needed"}).status_code == 200)

# ---------------- hold / resume
check("mentor cannot put on hold", sachini.post(f"{BASE}/internships/{A}/action", json={"action": "hold", "reason": "x"}).status_code == 403)
check("HR holds", hr.post(f"{BASE}/internships/{A}/action", json={"action": "hold", "reason": "Medical"}).status_code == 200)
r = intern.post(f"{BASE}/internships/{A}/checkin", json={"note": "x"})
check("no check-in while on hold", r.status_code in (409, 422), r.text)
r = sachini.post(BASE + "/mentor/tasks", json={"internship_ids": [A], "title": "Held", "scheduled_date": future[0], "due_date": future[0]})
check("no task planning while on hold", r.status_code == 409, r.text)
check("HR resumes", hr.post(f"{BASE}/internships/{A}/action", json={"action": "resume"}).status_code == 200)

# ---------------- completion + certificate (Kavindu)
ov2 = hr.get(f"{BASE}/internships/{B}").json()["internship"]
check("B is pending completion", ov2["status"] == "pending_completion", ov2["status"])
check("checklist all met for B", ov2["checklist"]["all_met"], ov2["checklist"])
check("score computed", ov2["score"]["score"] > 80, ov2["score"])
check("no certificate before completion", hr.post(f"{BASE}/internships/{B}/certificates/generate").status_code == 409)
r = hr.post(f"{BASE}/internships/{B}/action", json={"action": "complete"})
check("HR completes internship", r.status_code == 200, r.text)
r = hr.post(f"{BASE}/internships/{B}/certificates/generate")
check("generate certificate", r.status_code == 200, r.text)
cid = r.json()["id"]
check("student cannot see draft certificate", intern2.get(f"{BASE}/certificates/{cid}").status_code == 404)
check("mentor cannot issue", dilan.post(f"{BASE}/certificates/{cid}/issue").status_code == 403)
r = hr.post(f"{BASE}/certificates/{cid}/issue")
check("HR issues certificate", r.status_code == 200, r.text)
c = intern2.get(f"{BASE}/certificates/{cid}").json()["certificate"]
check("certificate data snapshot", c["data"]["student_name"] == "Kavindu Rajapaksha" and c["number"].startswith("INT-"), c)
check("internship certified", hr.get(f"{BASE}/internships/{B}").json()["internship"]["status"] == "certified")
pub = requests.get(f"{BASE}/verify/{c['number']}").json()["result"]
check("public verify: valid", pub["status"] == "valid" and "email" not in str(pub), pub)
check("verify not found", requests.get(f"{BASE}/verify/INT-2020-AAAAAA").json()["result"]["status"] == "not_found")
r = hr.post(f"{BASE}/certificates/{cid}/reissue", json={"reason": "Name spelling", "student_name": "Kavindu R. Rajapaksha"})
check("reissue", r.status_code == 200, r.text)
pub = requests.get(f"{BASE}/verify/{c['number']}").json()["result"]
check("old number superseded with replacement", pub["status"] == "superseded" and pub["replacement"], pub)
new = r.json()["id"]
r = admin.post(f"{BASE}/certificates/{new}/revoke", json={"reason": "Fraud check"})
check("admin revokes", r.status_code == 200, r.text)
newnum = sql(f"SELECT number FROM certificates WHERE id={new}")
check("verify shows revoked", requests.get(f"{BASE}/verify/{newnum}").json()["result"]["status"] == "revoked")
reg = admin.get(BASE + "/admin/certificates").json()
check("admin registry lists 2", reg["total"] == 2, reg)
check("company registry", hr.get(BASE + "/company/certificates").json()["total"] == 2)

# ---------------- staff invite / holidays / settings
sid = int(sql("SELECT id FROM staff WHERE email='tharindu@techlabs.local'"))
r = hr.post(f"{BASE}/company/staff/{sid}/invite")
check("invite creates mentor login", r.status_code == 200 and sql(f"SELECT COUNT(*) FROM users WHERE email='tharindu@techlabs.local' AND role='mentor'") == "1", r.text)
r = hr.post(BASE + "/company/holidays", json={"date": future[5], "name": "Test holiday"})
check("add holiday", r.status_code == 200, r.text)
hl = hr.get(BASE + "/company/holidays").json()["holidays"]
hid = next(h["id"] for h in hl if h["name"] == "Test holiday")
check("delete holiday", hr.delete(f"{BASE}/company/holidays/{hid}").status_code == 200)
st = admin.get(BASE + "/admin/settings").json()
r = admin.put(BASE + "/admin/settings", json={"weight_logs": 50})
check("weights must sum to 100", r.status_code == 422, r.text)
r = admin.put(BASE + "/admin/settings", json={"late_after": "9am"})
check("time setting validated", r.status_code == 422, r.text)
ci = hr.get(BASE + "/company/internships?metrics=1").json()["internships"]
check("company internships carry metrics", any("metrics" in x for x in ci), ci[:1])
cd = hr.get(BASE + "/company/dashboard").json()
check("company dashboard phase 2 counts", "approvals" in cd and "at_risk" in cd, cd)
mi = sachini.get(BASE + "/mentor/interns").json()["interns"]
check("mentor interns list", len(mi) == 1)
r = sachini.put(BASE + "/mentor/profile", json={"availability": "on_leave", "unavailable_until": future[3], "skills": ["PHP"]})
check("mentor sets out of office", r.status_code == 200, r.text)

failed = [n for n, ok in results if not ok]
print(f"\n{len(results) - len(failed)}/{len(results)} passed")
sys.exit(1 if failed else 0)
