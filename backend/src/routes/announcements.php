<?php
declare(strict_types=1);

/*
 * Announcements. The admin writes to everyone or one role; company HR to its interns and/or
 * mentors (optionally one posting's interns); a mentor to their own interns. Each one can be
 * scheduled, set to expire, withdrawn, and optionally emailed.
 */

use App\{Announcements as A, Audit, Auth, Db, Http, Router};
use function App\{fail, iso, now, str, to_utc};

/** @var Router $router */

const ANN_AUDIENCES = [
    'platform' => ['all' => 'Everyone', 'student' => 'Students', 'company' => 'Companies', 'mentor' => 'Mentors'],
    'company' => ['interns' => 'Our interns', 'mentors' => 'Our mentors', 'all' => 'Interns and mentors'],
    'mentor' => ['interns' => 'My interns'],
];

/** The scope the signed-in user writes in, plus the owner columns. */
$annScope = function (): array {
    $u = Auth::user();
    return match ($u['role']) {
        'admin' => ['platform', ['company_id' => null, 'staff_id' => null]],
        'company' => ['company', ['company_id' => Auth::companyId(), 'staff_id' => null]],
        'mentor' => ['mentor', ['company_id' => (int)$u['company_id'], 'staff_id' => (int)$u['staff_id']]],
        default => fail('You cannot send announcements.', 403),
    };
};

/** Load an announcement the current user manages. */
$annOwn = function (int $id) use ($annScope): array {
    [$scope, $owner] = $annScope();
    $a = Db::one("SELECT * FROM announcements WHERE id = ? AND scope = ?", [$id, $scope]);
    if (!$a || ($scope === 'company' && (int)$a['company_id'] !== $owner['company_id']) || ($scope === 'mentor' && (int)$a['staff_id'] !== $owner['staff_id'])) {
        fail('Announcement not found.', 404);
    }
    return $a;
};

$annOut = fn(array $a) => [
    'id' => (int)$a['id'], 'scope' => $a['scope'], 'audience' => $a['audience'], 'audience_label' => ANN_AUDIENCES[$a['scope']][$a['audience']] ?? $a['audience'],
    'posting_id' => $a['posting_id'] ? (int)$a['posting_id'] : null, 'posting_title' => $a['posting_title'] ?? null,
    'title' => $a['title'], 'body' => $a['body'], 'level' => $a['level'], 'starts_at' => iso($a['starts_at']), 'expires_at' => iso($a['expires_at']),
    'send_email' => (bool)$a['send_email'], 'status' => A::statusOf($a), 'recipients' => (int)$a['recipients'], 'delivered' => (bool)$a['delivered'],
    'dismissals' => (int)($a['dismissals'] ?? 0), 'created_by' => $a['author'] ?? null, 'created_at' => iso($a['created_at']),
];

/** Validate the editable fields. $lockAudience: the announcement was already delivered. */
$annFields = function (array $in, string $scope, array $owner, ?array $existing = null): array {
    $delivered = $existing && (int)$existing['delivered'];
    $data = [
        'title' => str($in, 'title', 190, true, 'Title'),
        'body' => str($in, 'body', 5000, true, 'Message'),
        'level' => ($in['level'] ?? 'info') === 'important' ? 'important' : 'info',
    ];
    $expires = !empty($in['expires_at']) ? to_utc((string)$in['expires_at']) : null;
    if (!empty($in['expires_at']) && !$expires) fail('Choose a valid expiry date.');
    if (!$delivered) {
        $aud = (string)($in['audience'] ?? '');
        if (!isset(ANN_AUDIENCES[$scope][$aud])) fail('Choose who should receive it.');
        $data['audience'] = $aud;
        $starts = !empty($in['starts_at']) ? to_utc((string)$in['starts_at']) : now();
        if (!$starts) fail('Choose a valid start date.');
        if ($starts < now()) $starts = now();
        $data['starts_at'] = $starts;
        $data['send_email'] = !empty($in['send_email']) ? 1 : 0;
        $data['posting_id'] = null;
        if ($scope === 'company' && !empty($in['posting_id'])) {
            if ($aud === 'mentors') fail('A posting filter only applies to interns.');
            $pid = (int)$in['posting_id'];
            if (!Db::value("SELECT 1 FROM postings WHERE id = ? AND company_id = ?", [$pid, $owner['company_id']])) fail('Choose one of your postings.');
            $data['posting_id'] = $pid;
        }
    }
    $start = $data['starts_at'] ?? $existing['starts_at'];
    if ($expires && $expires <= $start) fail('The expiry must be after the start.');
    $data['expires_at'] = $expires;
    return $data;
};

// ---------------------------------------------------------------- what I see

$router->get('/announcements', function () {
    return ['announcements' => A::forUser(Auth::user())];
}, ['student', 'company', 'mentor']);

$router->post('/announcements/{id}/dismiss', function ($p) {
    Db::exec("INSERT IGNORE INTO announcement_dismissals (announcement_id, user_id, created_at) VALUES (?, ?, ?)", [(int)$p['id'], Auth::id(), now()]);
    return ['message' => 'Dismissed.'];
}, ['student', 'company', 'mentor']);

// ---------------------------------------------------------------- what I send

$router->get('/announcements/manage', function () use ($annScope, $annOut) {
    [$scope, $owner] = $annScope();
    $where = 'a.scope = ?';
    $params = [$scope];
    if ($scope === 'company') { $where .= ' AND a.company_id = ?'; $params[] = $owner['company_id']; }
    if ($scope === 'mentor') { $where .= ' AND a.staff_id = ?'; $params[] = $owner['staff_id']; }
    $rows = Db::all("SELECT a.*, u.name author, p.title posting_title, (SELECT COUNT(*) FROM announcement_dismissals d WHERE d.announcement_id = a.id) dismissals
        FROM announcements a JOIN users u ON u.id = a.created_by LEFT JOIN postings p ON p.id = a.posting_id WHERE $where ORDER BY a.id DESC LIMIT 200", $params);
    $postings = $scope === 'company' ? Db::all("SELECT id, title FROM postings WHERE company_id = ? AND status NOT IN ('draft','deleted') ORDER BY id DESC", [$owner['company_id']]) : [];
    $audiences = [];
    foreach (ANN_AUDIENCES[$scope] as $k => $v) $audiences[] = ['value' => $k, 'label' => $v];
    return ['announcements' => array_map($annOut, $rows), 'audiences' => $audiences,
        'postings' => array_map(fn($p) => ['value' => (int)$p['id'], 'label' => $p['title']], $postings)];
}, ['admin', 'company', 'mentor']);

$router->post('/announcements', function () use ($annScope, $annFields) {
    [$scope, $owner] = $annScope();
    $data = $annFields(Http::input(), $scope, $owner);
    $id = Db::insert('announcements', $data + $owner + ['scope' => $scope, 'created_by' => Auth::id(), 'created_at' => now()]);
    $count = A::recipients(Db::one("SELECT * FROM announcements WHERE id = ?", [$id]));
    Audit::log('announcement_created', 'announcement', $id, null, ['audience' => $data['audience'], 'title' => $data['title']]);
    $sent = A::deliver($id);
    $scheduled = $data['starts_at'] > now();
    return ['id' => $id, 'message' => $scheduled ? 'Announcement scheduled. It will reach ' . count($count) . ' people when it starts.'
        : "Announcement published to $sent " . ($sent === 1 ? 'person' : 'people') . '.'];
}, ['admin', 'company', 'mentor']);

$router->put('/announcements/{id}', function ($p) use ($annScope, $annOwn, $annFields) {
    [$scope, $owner] = $annScope();
    $a = $annOwn((int)$p['id']);
    if (in_array(A::statusOf($a), ['withdrawn', 'expired'], true)) fail('This announcement has ended and cannot be edited.', 409);
    $data = $annFields(Http::input(), $scope, $owner, $a);
    Db::update('announcements', $data + ['updated_at' => now()], 'id = ?', [$a['id']]);
    Audit::log('announcement_updated', 'announcement', $a['id'], ['title' => $a['title']], ['title' => $data['title']]);
    A::deliver((int)$a['id']);
    return ['message' => 'Announcement updated.'];
}, ['admin', 'company', 'mentor']);

$router->post('/announcements/{id}/withdraw', function ($p) use ($annOwn) {
    $a = $annOwn((int)$p['id']);
    if ($a['withdrawn_at']) fail('Already withdrawn.', 409);
    Db::update('announcements', ['withdrawn_at' => now(), 'updated_at' => now()], 'id = ?', [$a['id']]);
    Audit::log('announcement_withdrawn', 'announcement', $a['id']);
    return ['message' => 'Announcement withdrawn. It no longer shows to anyone.'];
}, ['admin', 'company', 'mentor']);
