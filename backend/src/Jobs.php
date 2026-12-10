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

        // Active / extended internships whose end date passed -> Pending completion
        foreach (Db::all("SELECT id, company_id FROM internships WHERE status IN ('active','extended') AND end_date < ?", [$today]) as $i) {
            Db::tx(fn() => Workflow::internship((int)$i['id'], 'pending_completion', 'End date reached', null));
            Notify::company((int)$i['company_id'], 'internship', 'An internship reached its end date', 'Review the completion checklist.', '/company/interns');
        }
    }
}
