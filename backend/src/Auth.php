<?php
declare(strict_types=1);

namespace App;

class Auth
{
    private static $user = false;

    /** The logged-in user row (or null). Re-validated against the DB on every request. */
    public static function user(): ?array
    {
        if (self::$user !== false) return self::$user;
        self::$user = null;
        $id = $_SESSION['uid'] ?? null;
        if (!$id) return null;

        $u = Db::one("SELECT id, email, role, status, name, password_changed_at, email_verified_at FROM users WHERE id = ? AND deleted_at IS NULL", [$id]);
        $loginAt = $_SESSION['login_at'] ?? 0;
        // Idle timeout (spec J: session expires; the app sends the user to sign in and keeps drafts locally).
        $idle = (int)env('SESSION_IDLE_MINUTES', '120') * 60;
        $seen = $_SESSION['seen'] ?? $loginAt;
        if (!$u || $u['status'] !== 'active' || ($u['password_changed_at'] && strtotime($u['password_changed_at'] . ' UTC') > $loginAt) || ($idle > 0 && time() - $seen > $idle)) {
            self::logout();
            return null;
        }
        $_SESSION['seen'] = time();
        if ($u['role'] === 'company') {
            $c = Db::one("SELECT id, status FROM companies WHERE owner_user_id = ?", [$id]);
            $u['company_id'] = $c ? (int)$c['id'] : null;
            $u['company_status'] = $c['status'] ?? null;
        }
        if ($u['role'] === 'mentor') {
            $s = Db::one("SELECT s.id, s.company_id, s.is_active, c.status company_status FROM staff s JOIN companies c ON c.id = s.company_id WHERE s.user_id = ?", [$id]);
            if (!$s || !(int)$s['is_active'] || $s['company_status'] === 'deactivated') {
                self::logout();
                return null;
            }
            $u['staff_id'] = (int)$s['id'];
            $u['company_id'] = (int)$s['company_id'];
            $u['company_status'] = $s['company_status'];
        }
        $u['id'] = (int)$u['id'];
        self::$user = $u;
        return $u;
    }

    public static function id(): int
    {
        $u = self::user();
        if (!$u) fail('Please sign in to continue.', 401);
        return $u['id'];
    }

    public static function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$user['id'];
        $_SESSION['login_at'] = time();
        $_SESSION['seen'] = time();
        self::$user = false;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        self::$user = null;
    }

    /** Company id of the logged-in HR user; fails if none. */
    public static function companyId(bool $mustBeVerified = false): int
    {
        $u = self::user();
        if (!$u || $u['role'] !== 'company' || !$u['company_id']) fail('Company account required.', 403);
        if ($mustBeVerified && $u['company_status'] !== 'verified') {
            $msg = [
                'pending' => 'Your company is waiting for verification by the administrator.',
                'rejected' => 'Your company verification was rejected. Update your profile and resubmit.',
                'suspended' => 'Your company account is suspended.',
                'deactivated' => 'Your company account is deactivated.',
            ][$u['company_status']] ?? 'Your company is not verified.';
            fail($msg, 403);
        }
        return $u['company_id'];
    }

    public static function validatePassword(string $pw): void
    {
        if (strlen($pw) < 8 || !preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) {
            fail('Password must be at least 8 characters and contain letters and numbers.');
        }
    }
}
