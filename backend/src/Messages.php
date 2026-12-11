<?php
declare(strict_types=1);

namespace App;

class Messages
{
    /** Unread messages for a user across their conversations (for the menu badge). */
    public static function unread(array $u): int
    {
        $uid = (int)$u['id'];
        [$where, $params, $threads] = match ($u['role']) {
            'student' => ['i.student_id = ?', [$uid], "'mentor','hr'"],
            'mentor' => ["(i.mentor_staff_id = ? OR (i.backup_mentor_staff_id = ? AND s.availability <> 'available'))", [$u['staff_id'], $u['staff_id']], "'mentor'"],
            'company' => ['i.company_id = ?', [$u['company_id']], "'hr'"],
            default => [null, [], ''],
        };
        if ($where === null) return 0;
        return (int)Db::value("SELECT COUNT(*) FROM messages msg JOIN internships i ON i.id = msg.internship_id LEFT JOIN staff s ON s.id = i.mentor_staff_id
            WHERE $where AND msg.thread IN ($threads) AND msg.sender_id <> ?
            AND msg.id > COALESCE((SELECT r.last_read_id FROM message_reads r WHERE r.internship_id = msg.internship_id AND r.thread = msg.thread AND r.user_id = ?), 0)",
            array_merge($params, [$uid, $uid]));
    }
}
