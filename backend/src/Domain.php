<?php
declare(strict_types=1);

namespace App;

/** Shared domain logic used by several route files. */
class Domain
{
    // ---------------------------------------------------------------- student profile

    /** Profile completeness: 10 items x 10%. Name, university, degree, skills and CV are mandatory to apply. */
    public static function completeness(?array $p): array
    {
        $p = $p ?? [];
        $skills = json_list($p['skills'] ?? null);
        $items = [
            'name' => !empty($p['first_name']) && !empty($p['last_name']),
            'university' => !empty($p['university']),
            'degree' => !empty($p['degree']),
            'skills' => count($skills) > 0,
            'cv' => !empty($p['cv_file_id']),
            'phone' => !empty($p['phone']),
            'year_of_study' => !empty($p['year_of_study']),
            'gpa' => isset($p['gpa']) && $p['gpa'] !== null && $p['gpa'] !== '',
            'bio' => !empty($p['bio']),
            'links' => !empty($p['github']) || !empty($p['linkedin']) || !empty($p['portfolio']),
        ];
        $done = count(array_filter($items));
        $missingRequired = array_keys(array_filter(
            array_intersect_key($items, array_flip(['name', 'university', 'degree', 'skills', 'cv'])),
            fn($v) => !$v
        ));
        return ['percent' => $done * 10, 'items' => $items, 'missing_required' => $missingRequired];
    }

    public static function liveInternship(int $studentId): ?array
    {
        $in = "'" . implode("','", Workflow::LIVE_INTERNSHIP) . "'";
        return Db::one("SELECT * FROM internships WHERE student_id = ? AND status IN ($in) ORDER BY id DESC LIMIT 1", [$studentId]);
    }

    /** Returns null if the student may apply, or the reason they may not. */
    public static function applyBlockReason(int $studentId, array $posting): ?string
    {
        if ($posting['status'] !== 'published' || ($posting['company_status'] ?? 'verified') !== 'verified') return 'This internship is not accepting applications.';
        if ($posting['deadline'] < today()) return 'The application deadline has passed.';
        if (Db::value("SELECT 1 FROM applications WHERE posting_id = ? AND student_id = ?", [$posting['id'], $studentId])) {
            return 'You have already applied to this internship.';
        }
        if (self::liveInternship($studentId)) return 'You already have an active internship.';

        $profile = Db::one("SELECT * FROM student_profiles WHERE user_id = ?", [$studentId]);
        $c = self::completeness($profile);
        $min = Settings::int('min_profile_completeness');
        if ($c['percent'] < $min || $c['missing_required']) {
            $missing = $c['missing_required'] ? ' Missing: ' . implode(', ', $c['missing_required']) . '.' : '';
            return "Complete your profile to at least {$min}% before applying (yours is {$c['percent']}%).$missing";
        }

        $open = "'" . implode("','", Workflow::OPEN_APPLICATION) . "'";
        $active = (int)Db::value("SELECT COUNT(*) FROM applications WHERE student_id = ? AND status IN ($open)", [$studentId]);
        $max = Settings::int('max_active_applications');
        if ($active >= $max) return "You have reached the limit of $max active applications.";

        if ($posting['eligibility_min_gpa'] !== null && ($profile['gpa'] === null || (float)$profile['gpa'] < (float)$posting['eligibility_min_gpa'])) {
            return "Requires a minimum GPA of {$posting['eligibility_min_gpa']}.";
        }
        if ($posting['eligibility_min_year'] !== null && (int)($profile['year_of_study'] ?? 0) < (int)$posting['eligibility_min_year']) {
            return "Open to students in year {$posting['eligibility_min_year']} or above.";
        }
        if (!empty($posting['eligibility_degree']) && stripos((string)$profile['degree'], (string)$posting['eligibility_degree']) === false) {
            return "Open to {$posting['eligibility_degree']} students only.";
        }
        return null;
    }

    // ---------------------------------------------------------------- postings

    public static function postingRow(array $p): array
    {
        return [
            'id' => (int)$p['id'], 'version' => iso($p['updated_at'] ?? $p['created_at'] ?? null),
            'title' => $p['title'],
            'company_id' => (int)$p['company_id'],
            'company_name' => $p['company_name'] ?? null,
            'company_logo' => isset($p['logo_file_id']) && $p['logo_file_id'] ? (int)$p['logo_file_id'] : null,
            'company_city' => $p['company_city'] ?? null,
            'department' => $p['department_name'] ?? null,
            'department_id' => $p['department_id'] ? (int)$p['department_id'] : null,
            'description' => $p['description'],
            'responsibilities' => $p['responsibilities'],
            'required_skills' => json_list($p['required_skills']),
            'preferred_skills' => json_list($p['preferred_skills']),
            'eligibility_degree' => $p['eligibility_degree'],
            'eligibility_min_year' => $p['eligibility_min_year'] !== null ? (int)$p['eligibility_min_year'] : null,
            'eligibility_min_gpa' => $p['eligibility_min_gpa'] !== null ? (float)$p['eligibility_min_gpa'] : null,
            'seats' => (int)$p['seats'],
            'mode' => $p['mode'],
            'location' => $p['location'],
            'duration_weeks' => $p['duration_weeks'] !== null ? (int)$p['duration_weeks'] : null,
            'start_date' => $p['start_date'],
            'stipend_amount' => $p['stipend_amount'] !== null ? (float)$p['stipend_amount'] : null,
            'working_hours' => $p['working_hours'],
            'deadline' => $p['deadline'],
            'screening_questions' => json_list($p['screening_questions']),
            'status' => $p['status'],
            'review_comment' => $p['review_comment'] ?? null,
            'published_at' => iso($p['published_at'] ?? null),
            'created_at' => iso($p['created_at'] ?? null),
        ];
    }

    public static function postingSelect(): string
    {
        return "p.*, c.name AS company_name, c.logo_file_id, c.city AS company_city, c.status AS company_status, d.name AS department_name
                FROM postings p JOIN companies c ON c.id = p.company_id LEFT JOIN departments d ON d.id = p.department_id";
    }

    // ---------------------------------------------------------------- mentors

    public static function mentorLoad(int $staffId): int
    {
        return (int)Db::value("SELECT COUNT(*) FROM internships WHERE mentor_staff_id = ? AND status IN ('onboarding','active','on_hold','extended','pending_completion')", [$staffId]);
    }

    /** Mentor suggestions for an internship ranked by department, skill match, load and availability. */
    public static function mentorSuggestions(array $internship): array
    {
        $posting = Db::one("SELECT department_id, required_skills, preferred_skills FROM postings WHERE id = ?", [$internship['posting_id']]);
        $need = array_map('mb_strtolower', array_merge(json_list($posting['required_skills']), json_list($posting['preferred_skills'])));
        $staff = Db::all("SELECT s.*, d.name AS department_name FROM staff s LEFT JOIN departments d ON d.id = s.department_id
                          WHERE s.company_id = ? AND s.is_active = 1 AND s.can_mentor = 1", [$internship['company_id']]);
        $out = [];
        foreach ($staff as $s) {
            $skills = array_map('mb_strtolower', json_list($s['skills']));
            $match = $need ? (int)round(count(array_intersect($need, $skills)) / count(array_unique($need)) * 100) : 0;
            $load = self::mentorLoad((int)$s['id']);
            $sameDept = $posting['department_id'] && (int)$posting['department_id'] === (int)$s['department_id'];
            $available = $s['availability'] === 'available' || ($s['unavailable_until'] && $s['unavailable_until'] < $internship['start_date']);
            $full = $load >= (int)$s['max_interns'];
            $score = ($sameDept ? 50 : 0) + $match * 0.3 + ($full ? -40 : (1 - $load / max(1, (int)$s['max_interns'])) * 15) + ($available ? 5 : -20);
            $warnings = [];
            if (!$sameDept && $posting['department_id']) $warnings[] = 'Different department';
            if ($full) $warnings[] = 'At capacity';
            if (!$available) $warnings[] = $s['availability'] === 'on_leave' ? 'On leave around the start date' : 'Unavailable';
            $out[] = [
                'staff_id' => (int)$s['id'], 'name' => $s['name'], 'email' => $s['email'], 'designation' => $s['designation'],
                'department' => $s['department_name'], 'same_department' => $sameDept, 'skill_match' => $match,
                'load' => $load, 'capacity' => (int)$s['max_interns'], 'availability' => $s['availability'],
                'at_capacity' => $full, 'warnings' => $warnings, 'score' => round($score, 1),
            ];
        }
        usort($out, fn($a, $b) => $b['score'] <=> $a['score']);
        return $out;
    }

    public static function companyName(int $companyId): string
    {
        return (string)(Db::value("SELECT name FROM companies WHERE id = ?", [$companyId]) ?? 'Company');
    }

    public static function studentName(int $userId): string
    {
        $r = Db::one("SELECT u.name, sp.first_name, sp.last_name FROM users u LEFT JOIN student_profiles sp ON sp.user_id = u.id WHERE u.id = ?", [$userId]);
        if (!$r) return 'Student';
        $n = trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''));
        return $n !== '' ? $n : ($r['name'] ?? 'Student');
    }
}
