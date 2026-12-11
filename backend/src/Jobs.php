<?php
declare(strict_types=1);

namespace App;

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

        // Onboarding internships whose start date arrived -> Active
        foreach (Db::all("SELECT id, student_id FROM internships WHERE status = 'onboarding' AND start_date <= ?", [$today]) as $i) {
            Db::tx(fn() => Workflow::internship((int)$i['id'], 'active', 'Start date reached', null));
            Notify::user((int)$i['student_id'], 'internship', 'Your internship has started', 'Welcome aboard! Your internship is now active.', '/student/internship');
        }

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
