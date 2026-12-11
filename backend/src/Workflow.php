<?php
declare(strict_types=1);

namespace App;

/**
 * State machines from the specification (section 3). The server rejects any
 * transition that is not listed, and records who changed what, when and why.
 */
class Workflow
{
    public const COMPANY = [
        'pending' => ['verified', 'rejected'],
        'rejected' => ['pending'],
        'verified' => ['suspended', 'deactivated'],
        'suspended' => ['verified', 'deactivated'],
        'deactivated' => [],
    ];

    public const POSTING = [
        'draft' => ['pending_review', 'published', 'deleted'],
        'pending_review' => ['published', 'returned'],
        'returned' => ['pending_review', 'published', 'deleted'],
        'published' => ['paused', 'closed', 'filled', 'expired'],
        'paused' => ['published', 'closed'],
        'closed' => ['archived'],
        'filled' => ['published', 'archived'],
        'expired' => ['published', 'archived'],
        'archived' => [],
    ];

    public const APPLICATION = [
        'submitted' => ['under_review', 'withdrawn', 'rejected', 'auto_closed'],
        'under_review' => ['shortlisted', 'rejected', 'withdrawn', 'auto_closed'],
        'shortlisted' => ['interview_scheduled', 'selected', 'rejected', 'withdrawn', 'auto_closed'],
        'interview_scheduled' => ['interviewed', 'no_show', 'withdrawn', 'auto_closed'],
        'no_show' => ['interview_scheduled', 'rejected', 'auto_closed'],
        'interviewed' => ['selected', 'waitlisted', 'rejected', 'withdrawn', 'auto_closed'],
        'waitlisted' => ['selected', 'rejected', 'withdrawn', 'auto_closed'],
        'selected' => ['offer_issued', 'waitlisted', 'withdrawn', 'auto_closed'],
        'offer_issued' => ['offer_accepted', 'offer_declined', 'offer_expired', 'offer_withdrawn'],
        'offer_accepted' => ['offer_revoked'],
        'offer_declined' => [],
        'offer_expired' => [],
        'offer_withdrawn' => [],
        'offer_revoked' => [],
        'rejected' => [],
        'withdrawn' => [],
        'auto_closed' => [],
    ];

    /** Application statuses that still count as "active" for the per-student limit. */
    public const OPEN_APPLICATION = ['submitted', 'under_review', 'shortlisted', 'interview_scheduled', 'no_show', 'interviewed', 'waitlisted', 'selected', 'offer_issued'];

    public const OFFER = [
        'issued' => ['accepted', 'declined', 'expired', 'withdrawn'],
        'accepted' => ['revoked'],
        'declined' => [], 'expired' => [], 'withdrawn' => [], 'revoked' => [],
    ];

    public const INTERNSHIP = [
        'awaiting_mentor' => ['onboarding', 'active', 'cancelled'],
        'onboarding' => ['active', 'cancelled'],
        'active' => ['on_hold', 'extended', 'pending_completion', 'terminated', 'resigned'],
        'on_hold' => ['active', 'terminated'],
        'extended' => ['pending_completion', 'terminated', 'resigned', 'on_hold'],
        'pending_completion' => ['completed', 'extended', 'incomplete'],
        'completed' => ['certified'],
        'certified' => [], 'incomplete' => [], 'resigned' => [], 'terminated' => [], 'cancelled' => [],
    ];

    /** Internship statuses where the student is "in an internship". */
    public const LIVE_INTERNSHIP = ['awaiting_mentor', 'onboarding', 'active', 'on_hold', 'extended', 'pending_completion'];

    /** Negative transitions need a reason (global rule). */
    private const NEEDS_REASON = ['rejected', 'returned', 'suspended', 'deactivated', 'offer_withdrawn', 'offer_revoked', 'withdrawn_by_company', 'revoked', 'terminated', 'cancelled', 'closed_by_admin'];

    public static function assert(array $machine, string $from, string $to, string $what): void
    {
        if (!isset($machine[$from]) || !in_array($to, $machine[$from], true)) {
            fail("A $what cannot move from \"" . self::label($from) . "\" to \"" . self::label($to) . "\".", 409);
        }
    }

    public static function requireReason(string $to, ?string $reason): void
    {
        if (in_array($to, self::NEEDS_REASON, true) && trim((string)$reason) === '') {
            fail('Please give a reason for this action.');
        }
    }

    public static function label(string $s): string
    {
        return ucfirst(str_replace('_', ' ', $s));
    }

    /** Move an application and write its history row. */
    public static function application(int $appId, string $to, ?string $reason = null, ?int $by = null, bool $checkMachine = true): array
    {
        $app = Db::one("SELECT * FROM applications WHERE id = ? FOR UPDATE", [$appId]);
        if (!$app) fail('Application not found.', 404);
        if ($checkMachine) self::assert(self::APPLICATION, $app['status'], $to, 'application');
        Db::update('applications', ['status' => $to, 'updated_at' => now()] + ($to === 'rejected' && $reason ? ['rejection_reason' => $reason] : []), 'id = ?', [$appId]);
        Db::insert('application_status_history', [
            'application_id' => $appId,
            'from_status' => $app['status'],
            'to_status' => $to,
            'reason' => $reason,
            'changed_by' => $by ?? (Auth::user()['id'] ?? null),
            'created_at' => now(),
        ]);
        $app['from_status'] = $app['status'];
        $app['status'] = $to;
        return $app;
    }

    public static function internship(int $id, string $to, ?string $reason = null, ?int $by = null): array
    {
        $row = Db::one("SELECT * FROM internships WHERE id = ? FOR UPDATE", [$id]);
        if (!$row) fail('Internship not found.', 404);
        self::assert(self::INTERNSHIP, $row['status'], $to, 'internship');
        Db::update('internships', ['status' => $to, 'updated_at' => now()], 'id = ?', [$id]);
        Db::insert('internship_status_history', [
            'internship_id' => $id,
            'from_status' => $row['status'],
            'to_status' => $to,
            'reason' => $reason,
            'changed_by' => $by ?? (Auth::user()['id'] ?? null),
            'created_at' => now(),
        ]);
        $row['status'] = $to;
        return $row;
    }

    public static function posting(int $id, string $to, ?string $reason = null): array
    {
        $p = Db::one("SELECT * FROM postings WHERE id = ? FOR UPDATE", [$id]);
        if (!$p) fail('Posting not found.', 404);
        self::assert(self::POSTING, $p['status'], $to, 'posting');
        $data = ['status' => $to, 'updated_at' => now()];
        if ($to === 'published' && !$p['published_at']) $data['published_at'] = now();
        if ($to === 'returned') $data['review_comment'] = $reason;
        if ($to === 'deleted') $data['deleted_at'] = now();
        Db::update('postings', $data, 'id = ?', [$id]);
        Audit::log('posting_status', 'posting', $id, ['status' => $p['status']], ['status' => $to, 'reason' => $reason]);
        $p['from_status'] = $p['status'];
        $p['status'] = $to;
        return $p;
    }

    /**
     * Spec B: when a live posting is closed or taken down, every open application (not yet offered) becomes
     * Auto-closed and the student is told. Issued offers stay valid; accepted offers need the admin.
     * Call inside a transaction; notifications are queued after commit by Notify.
     */
    public static function closeApplications(int $postingId, string $why): int
    {
        $p = Db::one("SELECT id, title, company_id FROM postings WHERE id = ?", [$postingId]);
        $open = array_diff(self::OPEN_APPLICATION, ['offer_issued']);
        $in = implode(',', array_fill(0, count($open), '?'));
        $rows = Db::all("SELECT id, student_id FROM applications WHERE posting_id = ? AND status IN ($in)", array_merge([$postingId], array_values($open)));
        foreach ($rows as $a) {
            self::application((int)$a['id'], 'auto_closed', $why);
            Db::exec("UPDATE interviews SET status = 'cancelled', cancel_reason = 'Posting closed', updated_at = ? WHERE application_id = ? AND status = 'scheduled'", [now(), $a['id']]);
            Notify::user((int)$a['student_id'], 'application', "Application closed: {$p['title']}", "$why Your application was closed automatically.", '/student/applications');
        }
        $accepted = (int)Db::value("SELECT COUNT(*) FROM applications WHERE posting_id = ? AND status = 'offer_accepted'", [$postingId]);
        if ($accepted) Notify::role('admin', 'posting', "Closed posting has accepted offers: {$p['title']}", "$accepted student(s) already accepted an offer. Check their placements continue.", '/admin/internships');
        return count($rows);
    }

    /** Seats used on a posting: offers out + accepted. */
    public static function seatsTaken(int $postingId): array
    {
        $r = Db::one("SELECT
                SUM(status = 'offer_accepted') AS accepted,
                SUM(status = 'offer_issued') AS issued,
                SUM(status = 'selected') AS selected
            FROM applications WHERE posting_id = ?", [$postingId]);
        return ['accepted' => (int)$r['accepted'], 'issued' => (int)$r['issued'], 'selected' => (int)$r['selected']];
    }

    /** Re-evaluate Filled <-> Published after offers change. */
    public static function syncFilled(int $postingId): void
    {
        $p = Db::one("SELECT id, status, seats, deadline, company_id, title FROM postings WHERE id = ?", [$postingId]);
        if (!$p) return;
        $taken = self::seatsTaken($postingId);
        if ($p['status'] === 'published' && $taken['accepted'] >= (int)$p['seats']) {
            self::posting($postingId, 'filled', 'All seats accepted');
            Notify::company((int)$p['company_id'], 'posting', "\"{$p['title']}\" is now filled", 'All seats have accepted offers. The posting has been closed to new applications.', '/company/postings');
        } elseif ($p['status'] === 'filled' && $taken['accepted'] < (int)$p['seats'] && $p['deadline'] >= today()) {
            self::posting($postingId, 'published', 'A seat reopened');
            Notify::company((int)$p['company_id'], 'posting', "A seat reopened on \"{$p['title']}\"", 'An offer was declined or revoked. You can offer the seat to a waitlisted candidate.', '/company/postings');
        }
    }
}
