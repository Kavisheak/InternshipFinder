# Section 10 situations: how each one is handled

This page goes through every row of the specification's situation handbook (Section 10). For
each row it says how the system handles the situation and which test suite covers it. Run
every suite with `python backend/tests/run_all.py`.

The spec describes a *Coordinator* role. As agreed for this build, there is no separate
Coordinator role:

- Coordinator duties for placements, disputes, cases, certificates and policy go to the
  **InternFinder admin**.
- Mentor allocation goes to the **company HR**, because mentors are company staff.

"Supervisor" in the spec is the company **mentor**.

Suite names below: `p1`–`p4` are `test_phase1.py`–`test_phase4.py`, `acc` is
`test_access.py` and `sec` is `test_security.py`.

## A. Registration and accounts

| Situation | How it is handled | Tests |
| --- | --- | --- |
| Student email not on the institution list | The account is created as *Pending*. The admin approves or rejects it under **Users → Waiting for approval**, and the student gets an email either way. A pending student cannot sign in. The domain list is in Admin → Settings; leave it empty to accept any address. | p4 |
| Duplicate company registration number | Registration is blocked with a message to contact support. | p1 |
| Company not approved yet | HR can sign in and edit the profile. Postings can be saved as drafts but not published. | p1 |
| Company suspended | Postings are hidden. Placements that already exist continue. The admin is alerted. A *deactivated* company goes further: running internships go on hold so the admin can interrupt and reassign them. | p4 |
| Verification email expired | The link lasts 24 hours, and the user can ask for a new one. | p1 |
| Forgotten password | The reset link lasts 1 hour. Resetting signs the account out everywhere. | p1 |
| Staff member leaves | A mentor cannot be deactivated while they still have interns. HR must reassign them first, and task history moves with the intern. | p2 |

## B. Posting

| Situation | How it is handled | Tests |
| --- | --- | --- |
| Posting rejected | The company sees the admin's reason, edits the posting and resubmits it. | p1 |
| Deadline passes | The posting becomes *Expired*. Applications already under review can still be processed. | p1 |
| Company extends the deadline | Allowed only while the posting is Published or Expired and not Filled or Paused. Applicants are notified. | p4 |
| Company cancels a live posting | Every open application is *Auto-closed*, its interviews are cancelled and the students are notified. Accepted offers are left alone, and the admin is alerted to handle them. | p4 |
| Seats reduced below accepted offers | Blocked. | p1 |
| Material change after applications | A change to duration, stipend, location, mode or start date notifies every applicant. They can then withdraw without penalty, even with an offer in hand. | p4 |
| Prohibited content | The admin uses **Take down: prohibited content**. The posting closes, open applications auto-close and the company gets a warning. A second warning flags the company, and it shows in the Companies list. | p4 |

## C. Application

| Situation | How it is handled | Tests |
| --- | --- | --- |
| Applying after the deadline | Blocked. | p1 |
| Applying twice to the same posting | Blocked. | p1 |
| Over the application limit | Blocked, with the limit shown. The limit is set in Admin → Settings. | p1 |
| Ineligible student | The Apply button is disabled and the reason is shown. | p1 |
| Student already has a placement | The student cannot apply. | p1 |
| CV missing or profile incomplete | The application cannot be sent, and the student gets a link to their profile. | p1 |
| Withdrawal | Allowed until an offer is made. After that the student declines the offer instead, unless the posting changed materially (row B). | p1, p4 |
| No action on applications for 14 days | The company is reminded at 14 days and the admin is alerted at 21 days. Both thresholds are in settings. | p4 |

## D. Selection and offer

| Situation | How it is handled | Tests |
| --- | --- | --- |
| Several offers | The student can hold every offer until its deadline. Accepting one declines the others. | p1 |
| Offer deadline passes | The offer *Expires*, the seat returns to the company and the next waitlisted student can get an offer. | p1 |
| Student declines | The seat reopens and the waitlist is notified in order. | p1 |
| Company withdraws before acceptance | Allowed with a reason. The student is notified. | p1 |
| Company withdraws after acceptance | Not allowed directly. HR raises it with the admin. | p1 |
| Interview clash | Double booking is blocked for both the student and the company. | p1 |
| No-show | HR marks it and the student sees a warning. Three no-shows flag the profile for the admin. | p1 |
| More selected than seats | The extra students go on a waitlist automatically. | p1 |
| Internship found outside the platform | The admin creates a **manual placement** (Internships → Add placement) and records how it was verified. HR then assigns a mentor. | p4 |

## E. Mentor allocation

HR allocates mentors, because mentors are company staff.

| Situation | How it is handled | Tests |
| --- | --- | --- |
| No mentor with capacity | The placement stays *Awaiting mentor* and HR is alerted. Capacity can be raised, or an over-capacity exception given with a reason. | p2 |
| Mentor unavailable or on leave | The mentor is hidden from suggestions. | p2 |
| Mentor at the load cap | The mentor is left out of suggestions. A manual override needs a reason. | p2 |
| Conflict of interest | The conflict is recorded on the mentor, who is then excluded from suggestions for that student. | p2 |
| Student asks for a mentor change | The request goes to HR. The decision is recorded and the history kept. | p2 |
| Long leave mid-internship | HR reassigns the intern. Tasks and logs stay with the intern, and the new mentor gets a handover summary. | p2 |
| Not allocated within 5 days | The admin and HR get an escalation. The number of days is in settings. | p4 |

## F. Onboarding

| Situation | How it is handled | Tests |
| --- | --- | --- |
| Student has not confirmed the start by day 1 | The student sees **"Yes, I have started"**. The company and mentor are notified on day 1. After 3 days the placement shows *At risk*. | p4 |
| Company changes the start date | HR uses **Change start date**. The end date and planned tasks move by the same amount. The student must acknowledge the change, and the admin is told. | p4 |
| Student cancels before the start | The student sends a **Cancel before the start** request, and only the admin can approve it. When approved, the placement is *Cancelled*, the offer is revoked and the seat reopens. | p4 |
| Required documents not uploaded | The internship stays in *Onboarding* until the student's required uploads are done. The student and company get a daily reminder. | p4 |
| No mentor assigned | The internship cannot leave *Awaiting mentor*. | p2 |

## G. During the internship

| Situation | How it is handled | Tests |
| --- | --- | --- |
| Missed daily log | A reminder goes out at 8 PM local time on working days. The log is marked *Late* the next day and *Missed* after 72 hours. | p2, p4 |
| Absence without notice | The mentor marks the intern absent and the intern is notified. Three absences in a row make the intern *At risk*. | p2 |
| Leave request | The mentor approves or rejects it and HR can see the decision. Approved leave does not count against attendance. | p2 |
| Task not done on time | The task is marked *Overdue*. The mentor can extend it or mark it not completed. | p2 |
| Mentor slow to review (48 hours) | The mentor gets a reminder, and HR's dashboard shows the overdue reviews. | p4 |
| Mentor and supervisor disagree | Not applicable: one person, the company mentor, reviews logs. | — |
| Company changes the mentor | HR reassigns with a reason. Both mentors and the intern are notified, and the new mentor gets a handover summary. | p2 |
| Harassment or unsafe workplace | **Report a problem** opens a confidential case that only the admin sees. The admin can put the placement on hold straight away. | p3 |
| Misconduct | The mentor or HR raises it. The admin investigates and records the outcome. | p3 |
| Student resigns | The student sends a request with a reason, and HR approves it. The status becomes *Resigned*. Attendance so far is kept, and the student gets a participation letter instead of a certificate. | p2 |
| Company terminates the intern | A reason is required. The admin automatically gets a review case due in 3 working days, and the outcome is recorded. The intern can dispute the termination. | p3, p4 |
| Company shuts down or stops responding | The admin uses **Interrupt (company closed)**. Attended days are saved, and the admin can place the student with a new company, carrying those days over. | p4 |
| Extension needed | The student, mentor or company asks for it and HR approves. The end date and completion rules update. | p2 |
| Public holiday or company closure | These days are left out of working-day counts. | p2 |
| Placement suspended (on hold) | Check-in, task scheduling and log deadlines pause. On resume, the end date moves forward by the paused days. | p2 |

## H. Evaluation and completion

| Situation | How it is handled | Tests |
| --- | --- | --- |
| Evaluation not submitted | Reminders go out at 3, 7 and 14 days. At 14 days HR and the admin are told as well. HR can complete the internship with a written override note. | p4 |
| Score gap between mentor and supervisor | Not applicable: there is one evaluator, the company mentor. | — |
| Below the attendance threshold | Completion is blocked unless HR overrides with a reason or extends the internship. | p2 |
| Final report not submitted | Completion is blocked and reminders go out. The late window is in settings. | p2 |
| Student disputes the result | The student can dispute within 7 days. HR decides, with one appeal to the admin. The evaluation can be reopened **once**. | p3, p4 |
| Evaluation edited after release | Only possible when the dispute process reopens it. Version history is kept. | p3 |

## I. Certificate

| Situation | How it is handled | Tests |
| --- | --- | --- |
| Wrong name | The certificate is reissued and the old one is *Superseded*. | p2 |
| Lost certificate | The student can download it again at any time. | p2 |
| Fraud discovered | The admin revokes it. The verification page shows *Revoked*, and the student and company are notified. | p2 |
| Failed or terminated placement | No certificate. A participation letter can be issued instead. | p2 |
| Unknown number | The public page shows *Not found* and reveals nothing. | p2 |

## J. System and security

| Situation | How it is handled | Tests |
| --- | --- | --- |
| Two users edit the same record | Optimistic locking on postings, the company profile, tasks and evaluations. The second save gets a 409 and is asked to refresh, and nothing is overwritten. | p4 |
| Email delivery fails | The send is retried 3 times and the failure is logged. The in-app notification is still delivered. | p1 |
| Malicious or wrong file | Rejected with a clear message. Files are checked by their content, not their name. | sec |
| Session expires | Sessions end after 2 idle hours. The app sends the user to sign-in and returns them to the same page afterwards. Unsent daily logs and applications are kept as local drafts. (Cookie sessions are used instead of refresh tokens.) | sec |
| Unauthorised URL | The web app shows a 403 page. The API answers 403, and internship access is written to the audit log. Every route is tested for every role. | acc, p4 |
| Bulk import with errors | The admin uploads a CSV and sees a report for each row. Only the valid rows are imported, after confirmation. | p4 |
