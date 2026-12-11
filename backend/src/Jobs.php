<?php
declare(strict_types=1);

namespace App;

use DateTime;
use DateTimeZone;

/**
 * Time-based transitions (posting expiry, offer expiry, internship start).
 * Runs at most once a minute, piggy-backing on API requests, so no cron is needed
 * on XAMPP. `php database/migrate.php --jobs` runs it on demand.
 */
class Jobs
{
    public static function tick(bool $force = false): void
    {
        try {
            $last = (int)Settings::get('jobs_last_run');
            if (!$force && time() - $last < 60) return;
            Settings::set('jobs_last_run', (string)time());
            self::run();
        } catch (\Throwable $e) {
            error_log('[jobs] ' . $e->getMessage());
        }
    }

    /** Titles of the student's upload items on the onboarding checklist that are still missing. */
    public static function missingDocuments(int $internshipId): array
    {
        $i = Workspace::row($internshipId);
        if (!$i) return [];
        Workspace::ensureOnboarding($i);
        return array_column(Db::all("SELECT title FROM onboarding_items WHERE internship_id = ? AND kind = 'upload' AND owner = 'student' AND done_at IS NULL ORDER BY sort", [$internshipId]), 'title');
    }

    /** Local wall-clock time for evening reminders (setting `timezone`). */
    private static function localNow(): DateTime
    {
        try { $tz = new DateTimeZone((string)Settings::get('timezone')); } catch (\Throwable $e) { $tz = new DateTimeZone('Asia/Colombo'); }
        return new DateTime('now', $tz);
    }

    /** Section 10 reminders and escalations that depend on elapsed time. */
    private static function situationTimers(string $today): void
    {
        $system = ['id' => null, 'role' => 'system'];

        // C. Applications nobody opened: remind the company after N days, alert the admin 7 days later.
        $n = Settings::int('stale_application_days');
        foreach ([[0, $n, 1], [1, $n + 7, 2]] as [$from, $days, $to]) {
            $cut = gmdate('Y-m-d H:i:s', time() - $days * 86400);
            $rows = Db::all("SELECT a.id, p.company_id, c.name company FROM applications a JOIN postings p ON p.id = a.posting_id JOIN companies c ON c.id = p.company_id
                             WHERE a.status = 'submitted' AND a.stale_notice = ? AND a.created_at < ?", [$from, $cut]);
            $byCompany = [];
            foreach ($rows as $r) $byCompany[(int)$r['company_id']][] = $r;
            foreach ($byCompany as $cid => $apps) {
                Db::exec("UPDATE applications SET stale_notice = ? WHERE id IN (" . implode(',', array_map(fn($a) => (int)$a['id'], $apps)) . ")", [$to]);
                $k = count($apps);
                if ($to === 1) Notify::company($cid, 'application', "$k application(s) waiting more than $days days", 'Open them to move them to review. Students are waiting for an answer.', '/company/applications', true);
                else Notify::role('admin', 'company', "{$apps[0]['company']} has not opened $k application(s) in $days days", 'Consider contacting the company.', '/admin/companies');
            }
        }

        // E. No mentor assigned N days after the offer was accepted -> alert HR and the admin (once).
        $cut = gmdate('Y-m-d H:i:s', time() - Settings::int('allocation_escalate_days') * 86400);
        foreach (Db::all("SELECT i.id, i.company_id, c.name company FROM internships i JOIN companies c ON c.id = i.company_id
                          WHERE i.status = 'awaiting_mentor' AND i.allocation_escalated = 0 AND i.created_at < ?", [$cut]) as $i) {
            Db::update('internships', ['allocation_escalated' => 1], 'id = ?', [$i['id']]);
            $d = Settings::int('allocation_escalate_days');
            Notify::company((int)$i['company_id'], 'internship', "An intern has waited more than $d days for a mentor", 'Assign a mentor now, or raise a mentor\'s capacity.', '/company/mentors', true);
            Notify::role('admin', 'internship', "Mentor not assigned after $d days at {$i['company']}", '', '/admin/internships/' . $i['id']);
            Audit::log('allocation_escalated', 'internship', $i['id'], null, null, $system);
        }

        // F. Start not confirmed by the intern: tell HR and the mentor after day 1, flag At Risk after 3 days.
        foreach (Db::all("SELECT id, start_date, start_notice, company_id, student_id FROM internships
                          WHERE status IN ('active','extended') AND start_confirmed_at IS NULL AND start_notice < 2 AND start_date < ?", [$today]) as $r) {
            $late = (int)(new DateTime($r['start_date']))->diff(new DateTime($today))->days;
            $i = Workspace::row((int)$r['id']);
            if ((int)$r['start_notice'] === 0) {
                Db::update('internships', ['start_notice' => 1], 'id = ?', [$r['id']]);
                $msg = "{$i['student_name']} has not confirmed they started on {$r['start_date']}.";
                Notify::company((int)$r['company_id'], 'internship', 'Intern has not confirmed their start', $msg, Workspace::companyLink($i, 'onboarding'));
                Workspace::notifyMentor($i, 'internship', 'Intern has not confirmed their start', $msg, Workspace::mentorLink($i, 'onboarding'));
                Notify::user((int)$r['student_id'], 'internship', 'Please confirm you have started', 'Open the Onboarding tab and confirm your start.', '/student/internship?tab=onboarding', true);
            } elseif ($late >= 3) {
                Db::update('internships', ['start_notice' => 2], 'id = ?', [$r['id']]);
                Notify::company((int)$r['company_id'], 'internship', 'Internship flagged At Risk: start not confirmed', "{$i['student_name']} has not confirmed their start after $late days.", Workspace::companyLink($i, 'overview'));
                Workspace::notifyMentor($i, 'internship', 'Internship flagged At Risk: start not confirmed', "{$i['student_name']} has not confirmed their start after $late days.", Workspace::mentorLink($i, 'overview'));
            }
        }

        // G. Evening reminder when today's daily log is missing (local time, working days, not on leave).
        $local = self::localNow();
        if ($local->format('H:i') >= (string)Settings::get('log_reminder_time')) {
            $localDate = $local->format('Y-m-d');
            foreach (Db::all("SELECT i.id, i.student_id, i.company_id FROM internships i
                              WHERE i.status IN ('active','extended') AND i.start_date <= ? AND i.end_date >= ? AND (i.log_reminded_on IS NULL OR i.log_reminded_on <> ?)
                                AND NOT EXISTS (SELECT 1 FROM daily_logs l WHERE l.internship_id = i.id AND l.log_date = ? AND l.status <> 'draft')",
                             [$localDate, $localDate, $localDate, $localDate]) as $i) {
                Db::update('internships', ['log_reminded_on' => $localDate], 'id = ?', [$i['id']]);
                if (!Workspace::workingDays((int)$i['company_id'], $localDate, $localDate)) continue;
                if ((Workspace::leaveDays((int)$i['id'])[$localDate] ?? 0) >= 1) continue;
                Notify::user((int)$i['student_id'], 'log', 'Daily log reminder', "You have not submitted today's daily log yet. It becomes Late tomorrow.", '/student/internship?tab=logs');
            }
        }

        // G. Logs and tasks waiting for the mentor more than N hours -> remind the mentor once (HR sees the count).
        $cut = gmdate('Y-m-d H:i:s', time() - Settings::int('review_reminder_hours') * 3600);
        $waiting = [];
        foreach (['daily_logs' => 'log', 'tasks' => 'task'] as $table => $label) {
            $rows = Db::all("SELECT x.id, x.internship_id FROM $table x JOIN internships i ON i.id = x.internship_id
                             WHERE x.status = 'submitted' AND x.review_reminded = 0 AND x.submitted_at < ? AND i.status IN ('active','extended','on_hold','pending_completion')", [$cut]);
            if (!$rows) continue;
            Db::exec("UPDATE $table SET review_reminded = 1 WHERE id IN (" . implode(',', array_map(fn($r) => (int)$r['id'], $rows)) . ")");
            foreach ($rows as $r) $waiting[(int)$r['internship_id']][$label] = ($waiting[(int)$r['internship_id']][$label] ?? 0) + 1;
        }
        foreach ($waiting as $iid => $counts) {
            $i = Workspace::row($iid);
            $parts = [];
            foreach ($counts as $label => $k) $parts[] = "$k $label" . ($k > 1 ? 's' : '');
            Workspace::notifyMentor($i, 'review', "Reviews overdue for {$i['student_name']}", implode(' and ', $parts) . ' waiting more than ' . Settings::int('review_reminder_hours') . ' hours.', Workspace::mentorLink($i, 'overview'), true);
        }

        // H. Mentor evaluation not submitted 3, 7 and 14 days after its window opened; at 14 days HR and the admin are told.
        foreach (Db::all("SELECT id FROM internships WHERE status IN ('active','extended','pending_completion') AND (mid_eval_reminders < 3 OR final_eval_reminders < 3)") as $r) {
            $i = Workspace::row((int)$r['id']);
            foreach (['mid' => 'mid_eval_reminders', 'final' => 'final_eval_reminders'] as $k => $col) {
                $sent = (int)$i[$col];
                if ($sent >= 3) continue;
                $win = Workspace::evaluationWindow($i, $k);
                if (!$win['open']) continue;
                if (Db::value("SELECT 1 FROM evaluations WHERE internship_id = ? AND type = ? AND status IN ('submitted','approved')", [$i['id'], "mentor_$k"])) continue;
                $age = (int)(new DateTime($win['opens']))->diff(new DateTime($today))->days;
                $due = $age >= 14 ? 3 : ($age >= 7 ? 2 : ($age >= 3 ? 1 : 0));
                if ($due <= $sent) continue;
                Db::update('internships', [$col => $due], 'id = ?', [$i['id']]);
                $label = $k === 'mid' ? 'Mid-term' : 'Final';
                Workspace::notifyMentor($i, 'evaluation', "Reminder: $label evaluation for {$i['student_name']} is overdue", "It opened $age days ago.", Workspace::mentorLink($i, 'evaluations'), true);
                if ($due === 3) {
                    Notify::company((int)$i['company_id'], 'evaluation', "$label evaluation still missing for {$i['student_name']}", 'The mentor has not submitted it after 14 days. You can proceed with a written note on the completion checklist.', Workspace::companyLink($i, 'evaluations'));
                    Notify::role('admin', 'evaluation', "$label evaluation missing after 14 days: {$i['student_name']}", '', '/admin/internships/' . $i['id']);
                }
            }
        }
    }

    public static function run(): void
    {
        $today = today();
        $system = ['id' => null, 'role' => 'system'];

        // Postings past their deadline -> Expired
        foreach (Db::all("SELECT id, company_id, title FROM postings WHERE status = 'published' AND deadline < ?", [$today]) as $p) {
            Db::tx(function () use ($p) {
                Workflow::posting((int)$p['id'], 'expired', 'Deadline passed');
            });
            Notify::company((int)$p['company_id'], 'posting', "\"{$p['title']}\" has expired", 'The application deadline passed. Applicants already in review can still be processed. You can extend the deadline to reopen it.', '/company/postings');
        }

        // Postings expiring in 3 days -> reminder (once)
        foreach (Db::all("SELECT id, company_id, title FROM postings WHERE status = 'published' AND deadline = DATE_ADD(?, INTERVAL 3 DAY) AND expiry_reminded = 0", [$today]) as $p) {
            Db::update('postings', ['expiry_reminded' => 1], 'id = ?', [$p['id']]);
            Notify::company((int)$p['company_id'], 'posting', "\"{$p['title']}\" closes in 3 days", 'Extend the deadline if you need more applicants.', '/company/postings');
        }

        // Offers past their acceptance deadline -> Expired; seat returns
        foreach (Db::all("SELECT o.id, o.application_id, a.student_id, a.posting_id, p.title, p.company_id
                          FROM offers o JOIN applications a ON a.id = o.application_id JOIN postings p ON p.id = a.posting_id
                          WHERE o.status = 'issued' AND o.acceptance_deadline < ?", [now()]) as $o) {
            Db::tx(function () use ($o, $system) {
                Db::update('offers', ['status' => 'expired', 'updated_at' => now()], 'id = ?', [$o['id']]);
                Workflow::application((int)$o['application_id'], 'offer_expired', 'Offer deadline passed', null);
                Audit::log('offer_expired', 'offer', $o['id'], null, null, $system);
            });
            Notify::user((int)$o['student_id'], 'offer', "Your offer for \"{$o['title']}\" expired", 'The acceptance deadline passed without a response.', '/student/offers');
            Notify::company((int)$o['company_id'], 'offer', "Offer for \"{$o['title']}\" expired", 'The seat is available again. You can offer it to a waitlisted candidate.', '/company/offers');
            Workflow::syncFilled((int)$o['posting_id']);
        }

        // Onboarding internships whose start date arrived -> Active, but only once the required documents
        // are uploaded (spec F). Otherwise the intern and HR are reminded once a day.
        foreach (Db::all("SELECT id, student_id, company_id, docs_notice_on FROM internships WHERE status = 'onboarding' AND start_date <= ?", [$today]) as $i) {
            $missing = self::missingDocuments((int)$i['id']);
            if ($missing) {
                if ($i['docs_notice_on'] !== $today) {
                    Db::update('internships', ['docs_notice_on' => $today], 'id = ?', [$i['id']]);
                    $list = implode(', ', $missing);
                    Notify::user((int)$i['student_id'], 'onboarding', 'Upload your documents to start', "Your internship cannot start until you upload: $list.", '/student/internship?tab=onboarding', true);
                    Notify::company((int)$i['company_id'], 'onboarding', 'An intern cannot start yet', "Missing documents: $list.", '/company/interns/' . $i['id'] . '?tab=onboarding');
                }
                continue;
            }
            Db::tx(fn() => Workflow::internship((int)$i['id'], 'active', 'Start date reached', null));
            Notify::user((int)$i['student_id'], 'internship', 'Your internship has started', 'Welcome aboard! Confirm on the Onboarding tab that you have started.', '/student/internship?tab=onboarding');
        }

        self::situationTimers($today);

        // Daily logs not reviewed within N days are approved automatically (flagged "auto").
        $cut = gmdate('Y-m-d H:i:s', time() - Settings::int('log_auto_approve_days') * 86400);
        foreach (Db::all("SELECT l.id, l.log_date, i.student_id FROM daily_logs l JOIN internships i ON i.id = l.internship_id WHERE l.status = 'submitted' AND l.submitted_at < ?", [$cut]) as $l) {
            Db::update('daily_logs', ['status' => 'approved', 'auto_approved' => 1, 'reviewed_at' => now(), 'updated_at' => now()], 'id = ?', [$l['id']]);
            Notify::user((int)$l['student_id'], 'log', "Daily log for {$l['log_date']} auto-approved", 'It was not reviewed in time, so it was approved automatically.', '/student/internship?tab=logs');
        }

        // Overdue tasks: tell the intern once.
        foreach (Db::all("SELECT t.id, t.title, t.due_date, i.student_id FROM tasks t JOIN internships i ON i.id = t.internship_id
                          WHERE t.status IN ('scheduled','in_progress','revision_requested') AND t.due_date < ? AND t.overdue_notified = 0 AND i.status IN ('active','extended')", [$today]) as $t) {
            Db::update('tasks', ['overdue_notified' => 1], 'id = ?', [$t['id']]);
            Notify::user((int)$t['student_id'], 'task', "Task overdue: {$t['title']}", "It was due on {$t['due_date']}. Submit it or talk to your mentor.", '/student/internship?tab=tasks');
        }

        // Evaluations due: tell the mentor when the mid-term (50%) and final (last 5 working days) windows open.
        foreach (Db::all("SELECT id FROM internships WHERE status IN ('active','extended') AND (mid_eval_notified = 0 OR final_eval_notified = 0)") as $r) {
            $i = Workspace::row((int)$r['id']);
            foreach (['mid' => 'mid_eval_notified', 'final' => 'final_eval_notified'] as $k => $flag) {
                if ((int)$i[$flag] || !Workspace::evaluationWindow($i, $k)['open']) continue;
                Db::update('internships', [$flag => 1], 'id = ?', [$i['id']]);
                Workspace::notifyMentor($i, 'evaluation', ($k === 'mid' ? 'Mid-term' : 'Final') . " evaluation due for {$i['student_name']}", '', Workspace::mentorLink($i, 'evaluations'), true);
                if ($k === 'final') Notify::user((int)$i['student_id'], 'internship', 'Your internship is in its final days', 'Upload your final report, fill in the self-assessment and the feedback survey.', '/student/internship?tab=report');
            }
        }

        // Disputes HR has not responded to in time -> escalate to the admin.
        foreach (Db::all("SELECT c.*, co.owner_user_id FROM cases c JOIN companies co ON co.id = c.company_id
                          WHERE c.kind = 'dispute' AND c.status = 'open' AND c.handler = 'company' AND c.respond_by < ?", [$today]) as $c) {
            $days = Settings::int('dispute_response_days');
            Db::update('cases', ['status' => 'escalated', 'handler' => 'admin', 'escalated_at' => now(),
                'escalation_reason' => "HR did not respond within $days working days.", 'updated_at' => now()], 'id = ?', [$c['id']]);
            Db::insert('case_events', ['case_id' => $c['id'], 'role' => 'system', 'type' => 'status',
                'body' => "Escalated to the admin automatically: HR did not respond within $days working days.", 'created_at' => now()]);
            Audit::log('dispute_auto_escalated', 'case', $c['id'], null, null, $system);
            Notify::role('admin', 'case', "Dispute escalated: {$c['title']}", 'HR did not respond in time.', '/admin/cases/' . $c['id']);
            Notify::user((int)$c['raised_by'], 'case', "Your dispute went to the admin: {$c['title']}", 'HR did not respond in time, so the admin team will decide.', '/student/cases/' . $c['id']);
            if ($c['owner_user_id']) Notify::user((int)$c['owner_user_id'], 'case', "Dispute escalated: {$c['title']}", "It was not answered within $days working days.", '/company/disputes/' . $c['id']);
        }

        // Scheduled announcements whose start time arrived -> deliver.
        foreach (Db::all("SELECT id FROM announcements WHERE delivered = 0 AND withdrawn_at IS NULL AND starts_at <= ?", [now()]) as $a) {
            Announcements::deliver((int)$a['id']);
        }

        // Active / extended internships whose end date passed -> Pending completion
        foreach (Db::all("SELECT id, company_id FROM internships WHERE status IN ('active','extended') AND end_date < ?", [$today]) as $i) {
            Db::tx(fn() => Workflow::internship((int)$i['id'], 'pending_completion', 'End date reached', null));
            Notify::company((int)$i['company_id'], 'internship', 'An internship reached its end date', 'Review the completion checklist.', '/company/interns/' . $i['id'] . '?tab=completion');
        }
    }
}
