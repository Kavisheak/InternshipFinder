<?php
declare(strict_types=1);

/*
 * Messages: two threads per internship.
 *   mentor - the intern and their mentor write; HR and the admin can read it (it is part of the record).
 *   hr     - the intern and company HR write; the admin can read it. The mentor does not see it.
 * Messages cannot be edited or deleted.
 */

use App\{Auth, Db, Files, Http, Notify, Router, Workspace as W};
use function App\{fail, iso, now};

/** @var Router $router */

const MSG_THREADS = ['mentor', 'hr'];
const MSG_CLOSED = ['cancelled'];

/** What the viewer may do in a thread: ['read' => bool, 'write' => bool]. */
$msgAccess = function (array $i, string $thread): array {
    $v = $i['viewer'];
    $open = !in_array($i['status'], MSG_CLOSED, true);
    if ($thread === 'mentor') {
        $hasMentor = (bool)$i['mentor_staff_id'];
        return ['read' => $v !== 'mentor' || $hasMentor, 'write' => $open && $hasMentor && in_array($v, ['student', 'mentor'], true)];
    }
    return ['read' => $v !== 'mentor', 'write' => $open && in_array($v, ['student', 'company'], true)];
};

$msgThread = function (): string {
    $t = (string)(Http::query('thread') ?? (Http::input()['thread'] ?? ''));
    if (!in_array($t, MSG_THREADS, true)) fail('Choose a conversation.');
    return $t;
};

$markRead = function (int $iid, string $thread, int $uid): void {
    $max = (int)Db::value("SELECT COALESCE(MAX(id), 0) FROM messages WHERE internship_id = ? AND thread = ?", [$iid, $thread]);
    Db::exec("INSERT INTO message_reads (internship_id, thread, user_id, last_read_id) VALUES (?, ?, ?, ?)
              ON DUPLICATE KEY UPDATE last_read_id = GREATEST(last_read_id, VALUES(last_read_id))", [$iid, $thread, $uid, $max]);
};

/** Unread messages in a thread for a user (messages from others after their last read). */
$unread = fn(int $iid, string $thread, int $uid): int => (int)Db::value(
    "SELECT COUNT(*) FROM messages m WHERE m.internship_id = ? AND m.thread = ? AND m.sender_id <> ?
     AND m.id > COALESCE((SELECT last_read_id FROM message_reads r WHERE r.internship_id = m.internship_id AND r.thread = m.thread AND r.user_id = ?), 0)",
    [$iid, $thread, $uid, $uid]);

$msgOut = fn(array $m, int $uid) => [
    'id' => (int)$m['id'], 'body' => $m['body'], 'sender_name' => $m['sender_name'], 'sender_role' => $m['sender_role'],
    'mine' => (int)$m['sender_id'] === $uid, 'created_at' => iso($m['created_at']),
    'file' => $m['file_id'] ? ['id' => (int)$m['file_id'], 'name' => $m['file_name']] : null,
];

$router->get('/internships/{id}/messages', function ($p) use ($msgAccess, $msgThread, $markRead, $msgOut, $unread) {
    $i = W::access((int)$p['id']);
    $uid = Auth::id();
    $threads = [];
    foreach (MSG_THREADS as $t) {
        $a = $msgAccess($i, $t);
        if ($a['read']) $threads[] = ['key' => $t, 'can_write' => $a['write'], 'unread' => $unread((int)$i['id'], $t, $uid),
            'label' => $t === 'mentor' ? 'Mentor' . ($i['mentor_name'] ? " · {$i['mentor_name']}" : '') : 'HR · ' . $i['company_name']];
    }
    if (!Http::query('thread')) return ['threads' => $threads, 'messages' => []];
    $thread = $msgThread();
    $a = $msgAccess($i, $thread);
    if (!$a['read']) fail('You cannot see this conversation.', 403);
    $after = max(0, (int)Http::query('after', 0));
    $rows = Db::all("SELECT m.*, u.name sender_name, f.original_name file_name FROM messages m JOIN users u ON u.id = m.sender_id
        LEFT JOIN files f ON f.id = m.file_id WHERE m.internship_id = ? AND m.thread = ? AND m.id > ? ORDER BY m.id LIMIT 500", [$i['id'], $thread, $after]);
    if ($a['write']) $markRead((int)$i['id'], $thread, $uid);
    return ['threads' => $threads, 'thread' => $thread, 'can_write' => $a['write'], 'messages' => array_map(fn($m) => $msgOut($m, $uid), $rows)];
});

$router->post('/internships/{id}/messages', function ($p) use ($msgAccess, $msgThread, $markRead, $msgOut) {
    $i = W::access((int)$p['id']);
    $thread = $msgThread();
    if (!$msgAccess($i, $thread)['write']) fail('You cannot write in this conversation.', 403);
    $body = trim((string)(Http::input()['body'] ?? ''));
    if (mb_strlen($body) > 4000) fail('Messages can be up to 4000 characters.');
    $hasFile = Files::has('file');
    if ($body === '' && !$hasFile) fail('Write a message or attach a file.');
    $uid = Auth::id();
    $prev = (int)Db::value("SELECT COALESCE(MAX(id), 0) FROM messages WHERE internship_id = ? AND thread = ?", [$i['id'], $thread]);
    $fileId = null;
    if ($hasFile) {
        $fileId = Files::uploadAny('file', 'message');
        W::attach($fileId, (int)$i['id']);
    }
    $id = Db::insert('messages', ['internship_id' => $i['id'], 'thread' => $thread, 'sender_id' => $uid, 'sender_role' => $i['viewer'],
        'body' => $body !== '' ? $body : null, 'file_id' => $fileId, 'created_at' => now()]);
    $markRead((int)$i['id'], $thread, $uid);

    // Notify the other side only when this starts a new unread run, so a burst of messages is one notification.
    $sender = Auth::user()['name'] ?? 'Someone';
    $preview = $body !== '' ? mb_substr($body, 0, 140) : 'Sent a file';
    $recipients = [];
    if ($i['viewer'] === 'student') {
        if ($thread === 'mentor') {
            if ($i['mentor_user_id']) $recipients[] = [(int)$i['mentor_user_id'], W::mentorLink($i, 'messages')];
            if ($i['backup_user_id'] && $i['mentor_availability'] !== 'available') $recipients[] = [(int)$i['backup_user_id'], W::mentorLink($i, 'messages')];
        } else {
            if ($i['company_owner']) $recipients[] = [(int)$i['company_owner'], W::companyLink($i, 'messages')];
        }
    } else {
        $recipients[] = [(int)$i['student_id'], W::studentLink('messages')];
    }
    foreach ($recipients as [$rid, $link]) {
        $read = (int)Db::value("SELECT last_read_id FROM message_reads WHERE internship_id = ? AND thread = ? AND user_id = ?", [$i['id'], $thread, $rid]);
        if ($read >= $prev) Notify::user($rid, 'message', "New message from $sender", $preview, $link);
    }
    $m = Db::one("SELECT m.*, u.name sender_name, f.original_name file_name FROM messages m JOIN users u ON u.id = m.sender_id LEFT JOIN files f ON f.id = m.file_id WHERE m.id = ?", [$id]);
    return ['message' => $msgOut($m, $uid)];
});

/** The signed-in user's conversations with unread counts (students, mentors, company HR). */
$router->get('/messages/inbox', function () use ($unread) {
    $u = Auth::user();
    $uid = (int)$u['id'];
    [$where, $params, $threads] = match ($u['role']) {
        'student' => ['i.student_id = ?', [$uid], MSG_THREADS],
        'mentor' => ['(i.mentor_staff_id = ? OR (i.backup_mentor_staff_id = ? AND m.availability <> \'available\'))', [$u['staff_id'], $u['staff_id']], ['mentor']],
        'company' => ['i.company_id = ?', [$u['company_id']], ['hr']],
        default => ['1 = 0', [], []],
    };
    $rows = Db::all("SELECT i.id, i.status, i.mentor_staff_id, p.title, c.name company_name, m.name mentor_name,
            CONCAT_WS(' ', sp.first_name, sp.last_name) student_name
        FROM internships i JOIN postings p ON p.id = i.posting_id JOIN companies c ON c.id = i.company_id
        LEFT JOIN staff m ON m.id = i.mentor_staff_id LEFT JOIN student_profiles sp ON sp.user_id = i.student_id
        WHERE $where AND i.status NOT IN ('cancelled') ORDER BY i.id DESC", $params);
    $out = [];
    $total = 0;
    foreach ($rows as $r) {
        foreach ($threads as $t) {
            if ($t === 'mentor' && !$r['mentor_staff_id']) continue;
            $last = Db::one("SELECT m.body, m.file_id, m.created_at, m.sender_id FROM messages m WHERE m.internship_id = ? AND m.thread = ? ORDER BY m.id DESC LIMIT 1", [$r['id'], $t]);
            if (!$last && $u['role'] !== 'student') continue;
            $n = $unread((int)$r['id'], $t, $uid);
            $total += $n;
            $out[] = [
                'internship_id' => (int)$r['id'], 'thread' => $t, 'status' => $r['status'],
                'with' => $u['role'] === 'student' ? ($t === 'mentor' ? $r['mentor_name'] : $r['company_name'] . ' HR') : $r['student_name'],
                'subtitle' => $u['role'] === 'student' ? ($t === 'mentor' ? 'Your mentor · ' . $r['title'] : 'Company HR · ' . $r['title']) : $r['title'],
                'last_message' => $last ? ($last['body'] ?? 'Sent a file') : null, 'last_mine' => $last ? (int)$last['sender_id'] === $uid : false,
                'last_at' => $last ? iso($last['created_at']) : null, 'unread' => $n,
            ];
        }
    }
    usort($out, fn($a, $b) => strcmp((string)$b['last_at'], (string)$a['last_at']));
    return ['conversations' => $out, 'total_unread' => $total];
}, ['student', 'mentor', 'company']);

/** Badge count only (cheap enough to poll). */
$router->get('/messages/unread', fn() => ['unread' => \App\Messages::unread(Auth::user())]);
