"""Phase 3 API scenarios. Run through tests/run_all.py (it creates a throwaway database and server)."""
import os, subprocess, sys, requests, datetime as dt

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


def session(email):
    s = requests.Session()
    s.headers.update(H)
    r = s.post(BASE + "/auth/login", json={"email": email, "password": PW})
    assert r.status_code == 200, (email, r.text)
    return s


A = int(sql("SELECT i.id FROM internships i JOIN users u ON u.id=i.student_id WHERE u.email='intern@internfinder.local'"))
B = int(sql("SELECT i.id FROM internships i JOIN users u ON u.id=i.student_id WHERE u.email='intern2@internfinder.local'"))
intern, intern2 = session("intern@internfinder.local"), session("intern2@internfinder.local")
sachini, dilan = session("sachini@techlabs.local"), session("dilan@techlabs.local")
hr, admin, other = session("hr@techlabs.local"), session("admin@internfinder.local"), session("student@internfinder.local")

# ================= messages
r = intern.get(f"{BASE}/internships/{A}/messages").json()
keys = {t["key"]: t for t in r["threads"]}
check("intern sees mentor + hr threads", set(keys) == {"mentor", "hr"}, r)
check("seeded unread mentor message for intern", keys["mentor"]["unread"] == 1, keys)
r = sachini.get(f"{BASE}/internships/{A}/messages").json()
check("mentor only sees mentor thread", [t["key"] for t in r["threads"]] == ["mentor"], r)
check("mentor cannot read hr thread", sachini.get(f"{BASE}/internships/{A}/messages?thread=hr").status_code == 403)
check("other student 404 on messages", other.get(f"{BASE}/internships/{A}/messages?thread=mentor").status_code == 404)
check("dilan 404 on Sachini's intern messages", dilan.get(f"{BASE}/internships/{A}/messages?thread=mentor").status_code == 404)
r = hr.get(f"{BASE}/internships/{A}/messages?thread=mentor").json()
check("HR can read mentor thread but not write", len(r["messages"]) == 4 and r["can_write"] is False, r)
check("HR cannot post in mentor thread", hr.post(f"{BASE}/internships/{A}/messages", json={"thread": "mentor", "body": "x"}).status_code == 403)
check("admin reads hr thread read-only", admin.get(f"{BASE}/internships/{A}/messages?thread=hr").json()["can_write"] is False)
check("empty message rejected", intern.post(f"{BASE}/internships/{A}/messages", json={"thread": "mentor", "body": "  "}).status_code == 422)
check("too long rejected", intern.post(f"{BASE}/internships/{A}/messages", json={"thread": "mentor", "body": "x" * 4001}).status_code == 422)
m = intern.get(f"{BASE}/internships/{A}/messages?thread=mentor").json()
check("opening thread marks read", intern.get(f"{BASE}/messages/unread").json()["unread"] == 0, m)
notif_before = int(sql(f"SELECT COUNT(*) FROM notifications n JOIN users u ON u.id=n.user_id WHERE u.email='sachini@techlabs.local' AND n.type='message'"))
r = intern.post(f"{BASE}/internships/{A}/messages", json={"thread": "mentor", "body": "Thanks, see you Friday!"})
check("intern posts message", r.status_code == 200 and r.json()["message"]["mine"], r.text)
intern.post(f"{BASE}/internships/{A}/messages", json={"thread": "mentor", "body": "One more thing."})
notif_after = int(sql(f"SELECT COUNT(*) FROM notifications n JOIN users u ON u.id=n.user_id WHERE u.email='sachini@techlabs.local' AND n.type='message'"))
check("burst of 2 messages = 1 notification", notif_after - notif_before == 1, (notif_before, notif_after))
check("mentor unread = 2", sachini.get(f"{BASE}/messages/unread").json()["unread"] == 2)
inbox = sachini.get(f"{BASE}/messages/inbox").json()
check("mentor inbox lists conversation", len(inbox["conversations"]) == 1 and inbox["conversations"][0]["unread"] == 2, inbox)
last_id = m["messages"][-1]["id"]
r = sachini.get(f"{BASE}/internships/{A}/messages?thread=mentor&after={last_id}").json()
check("after= returns only new messages", len(r["messages"]) == 2, r)
files = {"file": ("note.pdf", b"%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF", "application/pdf")}
r = hr.post(f"{BASE}/internships/{A}/messages", data={"thread": "hr", "body": ""}, files=files)
check("HR sends a file in hr thread", r.status_code == 200 and r.json()["message"]["file"], r.text)
fid = r.json()["message"]["file"]["id"]
check("intern can download the file", intern.get(f"{BASE}/files/{fid}").status_code == 200)
check("other student cannot download", other.get(f"{BASE}/files/{fid}").status_code in (403, 404))
inbox = intern.get(f"{BASE}/messages/inbox").json()
check("intern inbox has 2 conversations", len(inbox["conversations"]) == 2 and inbox["total_unread"] == 1, inbox)
check("hr inbox", hr.get(f"{BASE}/messages/inbox").json()["conversations"][0]["thread"] == "hr")

# ================= disputes
d = intern.get(f"{BASE}/internships/{A}/disputes").json()
check("seeded dispute visible to intern", len(d["cases"]) == 1 and d["can_dispute"], d)
case1 = d["cases"][0]["id"]
day = d["cases"][0]["subject_date"]
check("duplicate attendance dispute blocked", intern.post(f"{BASE}/internships/{A}/disputes", json={"category": "attendance", "subject_date": day, "description": "x" * 30}).status_code == 409)
check("short description rejected", intern.post(f"{BASE}/internships/{A}/disputes", json={"category": "attendance", "subject_date": day, "description": "short"}).status_code == 422)
future = (dt.date.today() + dt.timedelta(days=3)).isoformat()
check("future attendance day rejected", intern.post(f"{BASE}/internships/{A}/disputes", json={"category": "attendance", "subject_date": future, "description": "x" * 30}).status_code == 422)
check("termination dispute rejected when not terminated", intern.post(f"{BASE}/internships/{A}/disputes", json={"category": "termination", "description": "x" * 30}).status_code == 409)
check("mentor cannot raise dispute", sachini.post(f"{BASE}/internships/{A}/disputes", json={"category": "attendance", "subject_date": day, "description": "x" * 30}).status_code == 403)
check("mentor sees dispute", sachini.get(f"{BASE}/cases/{case1}").status_code == 200)
check("dilan cannot see dispute", dilan.get(f"{BASE}/cases/{case1}").status_code == 404)
check("other student cannot see dispute", other.get(f"{BASE}/cases/{case1}").status_code == 404)
c = hr.get(f"{BASE}/cases/{case1}").json()
check("HR can resolve + escalate, has attendance context", c["case"]["can_resolve"] and c["case"]["can_escalate"] and c["case"]["attendance"]["date"] == day, c)
q = hr.get(f"{BASE}/company/disputes").json()
check("company dispute queue", q["total"] == 1, q)
dash = hr.get(f"{BASE}/company/dashboard").json()
check("company dashboard counts dispute", dash.get("open_disputes") == 1, dash)
ck = hr.get(f"{BASE}/internships/{A}").json()["internship"]["checklist"]["items"]
check("checklist has open-dispute item unmet", any(i["key"] == "disputes" and not i["met"] for i in ck), ck)
r = hr.post(f"{BASE}/cases/{case1}/comment", json={"body": "We are checking the door access log."})
check("HR comment -> responded", r.status_code == 200 and sql(f"SELECT status FROM cases WHERE id={case1}") == "responded", r.text)
check("student cannot resolve", intern.post(f"{BASE}/cases/{case1}/resolve", json={"outcome": "upheld", "decision": "x"}).status_code == 409)
check("resolve needs outcome", hr.post(f"{BASE}/cases/{case1}/resolve", json={"decision": "x"}).status_code == 422)
check("issue outcome not allowed on dispute", hr.post(f"{BASE}/cases/{case1}/resolve", json={"outcome": "action_taken", "decision": "x"}).status_code == 422)
r = hr.post(f"{BASE}/cases/{case1}/resolve", json={"outcome": "rejected", "decision": "The access log shows no entry that day."})
check("HR resolves (rejected)", r.status_code == 200 and sql(f"SELECT status FROM cases WHERE id={case1}") == "resolved", r.text)
c = intern.get(f"{BASE}/cases/{case1}").json()["case"]
check("intern can appeal HR decision", c["can_escalate"] and c["is_appeal"], c)
check("appeal needs a reason", intern.post(f"{BASE}/cases/{case1}/escalate", json={}).status_code == 422)
r = intern.post(f"{BASE}/cases/{case1}/escalate", json={"reason": "The access system was down that morning; IT can confirm."})
check("intern appeals -> escalated to admin", r.status_code == 200 and sql(f"SELECT CONCAT(status,'/',handler) FROM cases WHERE id={case1}") == "escalated/admin", r.text)
check("cannot appeal twice", intern.post(f"{BASE}/cases/{case1}/escalate", json={"reason": "again"}).status_code == 409)
check("HR can no longer resolve", hr.post(f"{BASE}/cases/{case1}/resolve", json={"outcome": "upheld", "decision": "x"}).status_code == 409)
aq = admin.get(f"{BASE}/admin/cases").json()
check("admin action queue has case", any(x["id"] == case1 for x in aq["cases"]), aq)
r = admin.post(f"{BASE}/cases/{case1}/resolve", json={"outcome": "upheld", "decision": "IT confirmed the outage. Mark the day present via a correction."})
check("admin resolves (final)", r.status_code == 200 and sql(f"SELECT resolved_role FROM cases WHERE id={case1}") == "admin", r.text)
check("no appeal after admin decision", intern.get(f"{BASE}/cases/{case1}").json()["case"]["can_escalate"] is False)
check("audit logged on internship", sql(f"SELECT COUNT(*) FROM audit_logs WHERE action='case_resolved' AND entity='internship' AND entity_id='{A}'") == "2")

# evaluation dispute with reopen (Kavindu, pending completion)
d2 = intern2.get(f"{BASE}/internships/{B}/disputes").json()
check("intern2 has 2 disputable evaluations", len(d2["disputable"]["evaluations"]) == 2, d2)
ev_final = [e for e in d2["disputable"]["evaluations"] if e["label"].startswith("Final")][0]["id"]
r = intern2.post(f"{BASE}/internships/{B}/disputes", json={"category": "evaluation", "evaluation_id": ev_final, "description": "The communication score ignores my two client demos."})
check("evaluation dispute raised", r.status_code == 200, r.text)
case2 = r.json()["id"]
check("dilan (mentor) notified", sql("SELECT COUNT(*) FROM notifications n JOIN users u ON u.id=n.user_id WHERE u.email='dilan@techlabs.local' AND n.type='case'") == "1")
r = hr.post(f"{BASE}/cases/{case2}/resolve", json={"outcome": "upheld", "decision": "Agreed, the mentor will revise.", "reopen_evaluation": True})
check("upheld with reopen -> evaluation returned", r.status_code == 200 and sql(f"SELECT status FROM evaluations WHERE id={ev_final}") == "returned", r.text)
ck = hr.get(f"{BASE}/internships/{B}").json()["internship"]["checklist"]
check("checklist now unmet (evaluation returned)", not ck["all_met"], ck)

# withdraw + auto-escalation
r = intern.post(f"{BASE}/internships/{A}/disputes", json={"category": "attendance", "subject_date": day, "description": "Raising again by mistake, will withdraw."})
case3 = r.json()["id"]
check("raise again after resolution allowed", r.status_code == 200, r.text)
check("HR cannot withdraw", hr.post(f"{BASE}/cases/{case3}/withdraw").status_code == 409)
check("intern withdraws", intern.post(f"{BASE}/cases/{case3}/withdraw").status_code == 200)
r = intern.post(f"{BASE}/internships/{A}/disputes", json={"category": "attendance", "subject_date": day, "description": "This one HR will ignore until it escalates."})
case4 = r.json()["id"]
sql(f"UPDATE cases SET respond_by = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE id={case4}")
subprocess.run(["php", "database/migrate.php", "--jobs"], cwd=BACKEND,
               env={**__import__("os").environ, "DB_NAME": DB, "MAIL_ENABLED": "0"}, capture_output=True)
check("unanswered dispute auto-escalates", sql(f"SELECT CONCAT(status,'/',handler) FROM cases WHERE id={case4}") == "escalated/admin")
check("auto-escalation event logged", sql(f"SELECT COUNT(*) FROM case_events WHERE case_id={case4} AND role='system'") == "1")

# ================= problem reports (confidential)
r = intern.post(f"{BASE}/cases", json={"category": "safety", "internship_id": A, "description": "The server room door is propped open and cables are across the walkway."})
check("intern reports a problem", r.status_code == 200, r.text)
issue = r.json()["id"]
check("HR cannot see confidential report", hr.get(f"{BASE}/cases/{issue}").status_code == 404)
check("mentor cannot see confidential report", sachini.get(f"{BASE}/cases/{issue}").status_code == 404)
check("not listed in internship disputes for HR", all(c["id"] != issue for c in hr.get(f"{BASE}/internships/{A}/disputes").json()["cases"]))
check("listed for the reporter", any(c["id"] == issue for c in intern.get(f"{BASE}/cases/mine").json()["cases"]))
check("admin sees report", admin.get(f"{BASE}/cases/{issue}").status_code == 200)
check("admin notified", sql("SELECT COUNT(*) FROM notifications n JOIN users u ON u.id=n.user_id WHERE u.role='admin' AND n.title LIKE 'New problem report%'") == "1")
pid = int(sql("SELECT id FROM postings WHERE status='published' LIMIT 1"))
r = other.post(f"{BASE}/cases", json={"category": "misleading_posting", "posting_id": pid, "description": "The stipend in the posting differs from what HR told me."})
check("student reports a posting", r.status_code == 200, r.text)
check("duplicate posting report blocked", other.post(f"{BASE}/cases", json={"category": "misleading_posting", "posting_id": pid, "description": "Again the same thing, twenty chars."}).status_code == 409)
check("report on someone else's internship 404", other.post(f"{BASE}/cases", json={"category": "safety", "internship_id": A, "description": "x" * 30}).status_code == 404)
check("dispute outcome rejected on issue", admin.post(f"{BASE}/cases/{issue}/resolve", json={"outcome": "upheld", "decision": "x"}).status_code == 422)
check("admin resolves report", admin.post(f"{BASE}/cases/{issue}/resolve", json={"outcome": "action_taken", "decision": "HR asked to fix the door."}).status_code == 200)
check("admin filter by kind", all(c["kind"] == "issue" for c in admin.get(f"{BASE}/admin/cases?kind=issue&status=all").json()["cases"]))

# ================= announcements
a = intern.get(f"{BASE}/announcements").json()["announcements"]
check("intern sees platform + company announcements", len(a) == 2, a)
check("other student sees only platform one", len(other.get(f"{BASE}/announcements").json()["announcements"]) == 1)
check("dilan (mentor) sees platform only", len(dilan.get(f"{BASE}/announcements").json()["announcements"]) == 1)
check("student cannot manage announcements", intern.get(f"{BASE}/announcements/manage").status_code == 403)
r = sachini.post(f"{BASE}/announcements", json={"title": "Stand-up moves to 9:30", "body": "From Monday our daily stand-up starts at 9:30.", "audience": "interns"})
check("mentor announces to own interns", r.status_code == 200 and "1 person" in r.json()["message"], r.text)
check("intern notified", sql("SELECT COUNT(*) FROM notifications n JOIN users u ON u.id=n.user_id WHERE u.email='intern@internfinder.local' AND n.type='announcement'") == "1")
check("intern2 (Dilan's intern) not notified", sql("SELECT COUNT(*) FROM notifications n JOIN users u ON u.id=n.user_id WHERE u.email='intern2@internfinder.local' AND n.type='announcement'") == "0")
check("mentor cannot target companies", sachini.post(f"{BASE}/announcements", json={"title": "x", "body": "y", "audience": "company"}).status_code == 422)
start = (dt.datetime.now(dt.timezone.utc) + dt.timedelta(days=2)).isoformat()
r = hr.post(f"{BASE}/announcements", json={"title": "Team lunch", "body": "Friday team lunch.", "audience": "all", "starts_at": start})
check("HR schedules announcement", r.status_code == 200 and "scheduled" in r.json()["message"], r.text)
sched = r.json()["id"]
check("scheduled not visible yet", all(x["id"] != sched for x in intern.get(f"{BASE}/announcements").json()["announcements"]))
check("not delivered yet", sql(f"SELECT delivered FROM announcements WHERE id={sched}") == "0")
check("expiry before start rejected", hr.post(f"{BASE}/announcements", json={"title": "x", "body": "y", "audience": "all", "starts_at": start, "expires_at": dt.datetime.now(dt.timezone.utc).isoformat()}).status_code == 422)
check("other posting rejected", hr.post(f"{BASE}/announcements", json={"title": "x", "body": "y", "audience": "interns", "posting_id": 999}).status_code == 422)
sql(f"UPDATE announcements SET starts_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 MINUTE) WHERE id={sched}")
subprocess.run(["php", "database/migrate.php", "--jobs"], cwd=BACKEND,
               env={**__import__("os").environ, "DB_NAME": DB, "MAIL_ENABLED": "0"}, capture_output=True)
check("jobs deliver scheduled announcement (2 interns + 2 mentors)", sql(f"SELECT CONCAT(delivered,'/',recipients) FROM announcements WHERE id={sched}") == "1/4", sql(f"SELECT CONCAT(delivered,'/',recipients) FROM announcements WHERE id={sched}"))
first = intern.get(f"{BASE}/announcements").json()["announcements"][0]["id"]
intern.post(f"{BASE}/announcements/{first}/dismiss")
check("dismiss flag", [x for x in intern.get(f"{BASE}/announcements").json()["announcements"] if x["id"] == first][0]["dismissed"])
check("other company cannot edit", dilan.put(f"{BASE}/announcements/{sched}", json={"title": "x", "body": "y"}).status_code == 404)
check("HR withdraws", hr.post(f"{BASE}/announcements/{sched}/withdraw").status_code == 200)
check("withdrawn hidden", all(x["id"] != sched for x in intern.get(f"{BASE}/announcements").json()["announcements"]))
mg = hr.get(f"{BASE}/announcements/manage").json()
check("manage list shows statuses", {x["status"] for x in mg["announcements"]} >= {"withdrawn", "live"} and mg["postings"], mg)
r = admin.post(f"{BASE}/announcements", json={"title": "Maintenance", "body": "Short downtime on Sunday.", "audience": "student", "level": "important"})
check("admin announces to students", r.status_code == 200, r.text)

# ================= reports
rp = admin.get(f"{BASE}/admin/reports").json()
check("admin report summary", rp["summary"]["placements"] >= 2 and rp["funnel"]["applications"] >= 1 and len(rp["by_month"]) >= 12, rp["summary"])
check("admin report tables", rp["by_company"] and rp["mentor_workload"] and rp["ratings"], {k: len(v) for k, v in rp.items() if isinstance(v, list)})
rp2 = admin.get(f"{BASE}/admin/reports?from=2020-01-01&to=2020-12-31").json()
check("date filter narrows results", rp2["summary"]["placements"] == 0 and rp2["summary"]["applications"] == 0, rp2["summary"])
cr = hr.get(f"{BASE}/company/reports").json()
check("company report", cr["summary"]["active_interns"] == 2 and len(cr["interns"]) == 2 and cr["mentors"], cr["summary"])
check("company report per posting", len(cr["by_posting"]) >= 1, cr["by_posting"])
check("company cannot see admin reports", hr.get(f"{BASE}/admin/reports").status_code == 403)
mr = sachini.get(f"{BASE}/mentor/reports").json()
check("mentor report", mr["summary"]["interns"] == 1 and mr["interns"][0]["internship_id"] == A, mr)
check("student blocked from reports", intern.get(f"{BASE}/mentor/reports").status_code == 403)
ad = admin.get(f"{BASE}/admin/dashboard").json()
check("admin dashboard cases count", "cases_to_handle" in ad and ad["certificates_issued"] >= 0, ad)

failed = [n for n, ok in results if not ok]
print(f"\n{len(results) - len(failed)}/{len(results)} passed")
sys.exit(1 if failed else 0)
