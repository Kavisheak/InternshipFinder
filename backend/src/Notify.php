<?php
declare(strict_types=1);

namespace App;

class Notify
{
    /** In-app notification, optionally also emailed. */
    public static function user(int $userId, string $type, string $title, string $body = '', string $link = '', bool $email = false): void
    {
        Db::insert('notifications', [
            'user_id' => $userId,
            'type' => $type,
            'title' => mb_substr($title, 0, 200),
            'body' => $body,
            'link' => $link,
            'created_at' => now(),
        ]);
        if ($email) {
            $u = Db::one("SELECT email, name FROM users WHERE id = ?", [$userId]);
            if ($u) Mailer::send($u['email'], $u['name'] ?? '', $title, $body, $link);
        }
    }

    public static function role(string $role, string $type, string $title, string $body = '', string $link = ''): void
    {
        foreach (Db::all("SELECT id FROM users WHERE role = ? AND status = 'active' AND deleted_at IS NULL", [$role]) as $u) {
            self::user((int)$u['id'], $type, $title, $body, $link);
        }
    }

    public static function company(int $companyId, string $type, string $title, string $body = '', string $link = '', bool $email = false): void
    {
        $owner = Db::value("SELECT owner_user_id FROM companies WHERE id = ?", [$companyId]);
        if ($owner) self::user((int)$owner, $type, $title, $body, $link, $email);
    }

    /** Notify a staff member through their mentor account (if they have one). */
    public static function staff(?int $staffId, string $type, string $title, string $body = '', string $link = '', bool $email = false): void
    {
        if (!$staffId) return;
        $uid = Db::value("SELECT user_id FROM staff WHERE id = ?", [$staffId]);
        if ($uid) self::user((int)$uid, $type, $title, $body, $link, $email);
    }
}
