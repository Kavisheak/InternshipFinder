<?php
declare(strict_types=1);

/*
 * Certificates: HR generates a draft (preview), issues it (irreversible), and can revoke it
 * or reissue a corrected version (the old one becomes Superseded). Anyone can verify a
 * certificate number on the public page without signing in.
 */

use App\{Audit, Auth, Db, Http, Notify, Router, Workflow, Workspace as W};
use function App\{fail, iso, now, str, today};

/** @var Router $router */

$certOut = function (array $c, bool $full = true): array {
    $data = json_decode($c['data'], true) ?: [];
    return [
        'id' => (int)$c['id'], 'internship_id' => (int)$c['internship_id'], 'kind' => $c['kind'], 'number' => $c['number'], 'version' => (int)$c['version'],
        'status' => $c['status'], 'issued_at' => iso($c['issued_at']), 'revoked_at' => iso($c['revoked_at']), 'revoke_reason' => $c['revoke_reason'],
        'reissue_reason' => $c['reissue_reason'], 'verify_count' => (int)$c['verify_count'], 'last_verified_at' => iso($c['last_verified_at']),
        'created_at' => iso($c['created_at']),
        'data' => $full ? $data : ['student_name' => $data['student_name'] ?? null, 'title' => $data['title'] ?? null, 'company_name' => $data['company_name'] ?? null],
    ];
};

$newNumber = function (): string {
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    do {
        $s = '';
        for ($k = 0; $k < 6; $k++) $s .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        $n = 'INT-' . gmdate('Y') . '-' . $s;
    } while (Db::value("SELECT 1 FROM certificates WHERE number = ?", [$n]));
    return $n;
};

/** Snapshot of everything printed on the certificate (later profile edits do not change an issued certificate). */
$snapshot = function (array $i, string $kind, ?string $nameOverride = null): array {
    $m = W::metrics($i);
    $score = W::finalScore($i, $m);
    $signatory = Db::one("SELECT u.name FROM companies c JOIN users u ON u.id = c.owner_user_id WHERE c.id = ?", [$i['company_id']]);
    return [
        'student_name' => $nameOverride ?: ($i['student_name'] ?: $i['student_email']),
        'university' => $i['university'], 'degree' => $i['degree'],
        'company_name' => $i['company_name'], 'company_city' => $i['company_city'], 'title' => $i['title'], 'department' => $i['department'],
        'start_date' => $i['start_date'], 'end_date' => $kind === 'completion' ? $i['end_date'] : min($i['end_date'], substr((string)($i['updated_at'] ?? today()), 0, 10)),
        'total_hours' => $m['logged_hours'], 'mentor_name' => $i['mentor_name'], 'mentor_designation' => $i['mentor_designation'],
        'signatory_name' => $signatory['name'] ?? null, 'signatory_title' => 'Human Resources',
        'grade' => $kind === 'completion' ? $score['grade'] : null, 'score' => $kind === 'completion' ? ($i['final_score'] !== null ? (float)$i['final_score'] : $score['score']) : null,
        'outcome' => $kind === 'participation' ? Workflow::label($i['status']) : 'Completed',
        'issue_date' => today(),
    ];
};

$ownCert = function (int $id) {
    $c = Db::one("SELECT * FROM certificates WHERE id = ?", [$id]);
    if (!$c) fail('Certificate not found.', 404);
    $i = W::access((int)$c['internship_id']);
    if ($i['viewer'] === 'student' && $c['status'] === 'generated') fail('Certificate not found.', 404);
    return [$c, $i];
};

$router->get('/internships/{id}/certificates', function ($p) use ($certOut) {
    $i = W::access((int)$p['id']);
    $where = $i['viewer'] === 'student' ? "AND status <> 'generated'" : '';
    $rows = Db::all("SELECT * FROM certificates WHERE internship_id = ? $where ORDER BY id DESC", [$i['id']]);
    return [
        'certificates' => array_map($certOut, $rows),
        'can_generate' => in_array($i['viewer'], ['company'], true) && in_array($i['status'], ['completed', 'incomplete', 'resigned', 'terminated'], true)
            && !Db::value("SELECT 1 FROM certificates WHERE internship_id = ? AND status = 'issued'", [$i['id']]),
        'kind' => $i['status'] === 'completed' ? 'completion' : (in_array($i['status'], ['incomplete', 'resigned', 'terminated'], true) ? 'participation' : null),
    ];
});

$router->post('/internships/{id}/certificates/generate', function ($p) use ($snapshot, $newNumber) {
    $i = W::access((int)$p['id']);
    W::only($i, ['company'], 'generate certificates');
    Auth::companyId(true);
    if ($i['status'] === 'completed') $kind = 'completion';
    elseif (in_array($i['status'], ['incomplete', 'resigned', 'terminated'], true)) $kind = 'participation';
    else fail($i['status'] === 'certified' ? 'A certificate has already been issued. Use reissue to correct it.' : 'A certificate can be generated only after completion is approved.', 409);
    if (Db::value("SELECT 1 FROM certificates WHERE internship_id = ? AND status = 'issued'", [$i['id']])) fail('A certificate has already been issued. Use reissue to correct it.', 409);
    $data = json_encode($snapshot($i, $kind), JSON_UNESCAPED_UNICODE);
    $draft = Db::one("SELECT id FROM certificates WHERE internship_id = ? AND status = 'generated'", [$i['id']]);
    if ($draft) {
        Db::update('certificates', ['data' => $data, 'kind' => $kind, 'updated_at' => now()], 'id = ?', [$draft['id']]);
        $id = (int)$draft['id'];
    } else {
        $id = Db::insert('certificates', ['internship_id' => $i['id'], 'kind' => $kind, 'number' => $newNumber(), 'status' => 'generated', 'data' => $data,
            'generated_by' => Auth::id(), 'created_at' => now()]);
    }
    Audit::log('certificate_generated', 'certificate', $id, null, ['kind' => $kind]);
    return ['id' => $id, 'message' => ($kind === 'completion' ? 'Certificate' : 'Participation letter') . ' generated. Preview it, then issue.'];
});

$router->get('/certificates/{id}', function ($p) use ($ownCert, $certOut) {
    [$c] = $ownCert((int)$p['id']);
    return ['certificate' => $certOut($c)];
});

$router->post('/certificates/{id}/issue', function ($p) use ($ownCert) {
    [$c, $i] = $ownCert((int)$p['id']);
    W::only($i, ['company'], 'issue certificates');
    Auth::companyId(true);
    if ($c['status'] !== 'generated') fail('Only a generated draft can be issued.', 409);
    Db::tx(function () use ($c, $i) {
        Db::update('certificates', ['status' => 'issued', 'issued_at' => now(), 'issued_by' => Auth::id(), 'updated_at' => now()], 'id = ?', [$c['id']]);
        if ($c['kind'] === 'completion' && $i['status'] === 'completed') Workflow::internship((int)$i['id'], 'certified', 'Certificate ' . $c['number'] . ' issued');
    });
    Audit::log('certificate_issued', 'certificate', $c['id'], null, ['number' => $c['number']]);
    $what = $c['kind'] === 'completion' ? 'certificate' : 'participation letter';
    Notify::user((int)$i['student_id'], 'certificate', "Your internship $what is ready", "Certificate number {$c['number']}. Download it and share the verification link.", W::studentLink('certificate'), true);
    W::notifyMentor($i, 'certificate', "{$i['student_name']}'s $what was issued", '', W::mentorLink($i));
    return ['message' => ucfirst($what) . ' issued and sent to the intern.'];
});

$router->post('/certificates/{id}/revoke', function ($p) use ($ownCert) {
    [$c, $i] = $ownCert((int)$p['id']);
    W::only($i, ['company', 'admin'], 'revoke certificates');
    if ($c['status'] !== 'issued') fail('Only an issued certificate can be revoked.', 409);
    $reason = str(Http::input(), 'reason', 2000, true);
    Db::update('certificates', ['status' => 'revoked', 'revoked_at' => now(), 'revoked_by' => Auth::id(), 'revoke_reason' => $reason, 'updated_at' => now()], 'id = ?', [$c['id']]);
    Audit::log('certificate_revoked', 'certificate', $c['id'], ['status' => 'issued'], ['status' => 'revoked', 'reason' => $reason]);
    Notify::user((int)$i['student_id'], 'certificate', "Certificate {$c['number']} was revoked", $reason, W::studentLink('certificate'), true);
    Notify::company((int)$i['company_id'], 'certificate', "Certificate {$c['number']} was revoked", $reason, W::companyLink($i, 'certificate'));
    return ['message' => 'Certificate revoked. The verification page now shows it as Revoked.'];
});

$router->post('/certificates/{id}/reissue', function ($p) use ($ownCert, $snapshot, $newNumber) {
    [$c, $i] = $ownCert((int)$p['id']);
    W::only($i, ['company', 'admin'], 'reissue certificates');
    if ($c['status'] !== 'issued') fail('Only an issued certificate can be reissued.', 409);
    $in = Http::input();
    $reason = str($in, 'reason', 2000, true);
    $name = str($in, 'student_name', 150);
    $data = $snapshot($i, $c['kind'], $name);
    $old = json_decode($c['data'], true) ?: [];
    // Keep the original grade / score; a reissue corrects details, it does not re-grade.
    foreach (['grade', 'score', 'end_date', 'outcome'] as $k) if (array_key_exists($k, $old)) $data[$k] = $old[$k];
    $id = Db::tx(function () use ($c, $data, $reason, $newNumber) {
        Db::update('certificates', ['status' => 'superseded', 'updated_at' => now()], 'id = ?', [$c['id']]);
        return Db::insert('certificates', ['internship_id' => $c['internship_id'], 'kind' => $c['kind'], 'number' => $newNumber(), 'version' => (int)$c['version'] + 1,
            'status' => 'issued', 'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'generated_by' => Auth::id(), 'issued_at' => now(), 'issued_by' => Auth::id(),
            'supersedes_id' => $c['id'], 'reissue_reason' => $reason, 'created_at' => now()]);
    });
    Audit::log('certificate_reissued', 'certificate', $id, ['number' => $c['number']], ['reason' => $reason]);
    Notify::user((int)$i['student_id'], 'certificate', 'Your certificate was reissued', "The old number {$c['number']} is now superseded. $reason", W::studentLink('certificate'), true);
    return ['id' => $id, 'message' => 'Certificate reissued with a new number. The old one is marked Superseded.'];
});

// ---------------------------------------------------------------- public verification

$router->get('/verify/{number}', function ($p) {
    $n = strtoupper(trim((string)$p['number']));
    $c = preg_match('/^INT-\d{4}-[A-Z0-9]{6}$/', $n) ? Db::one("SELECT * FROM certificates WHERE number = ? AND status <> 'generated'", [$n]) : null;
    if (!$c) return ['result' => ['status' => 'not_found', 'number' => $n]];
    Db::exec("UPDATE certificates SET verify_count = verify_count + 1, last_verified_at = ? WHERE id = ?", [now(), $c['id']]);
    $d = json_decode($c['data'], true) ?: [];
    $status = ['issued' => 'valid', 'revoked' => 'revoked', 'superseded' => 'superseded'][$c['status']];
    // Only the fields printed on the certificate; no contact details or other personal data.
    return ['result' => [
        'status' => $status, 'number' => $c['number'], 'kind' => $c['kind'], 'student_name' => $d['student_name'] ?? null, 'company_name' => $d['company_name'] ?? null,
        'title' => $d['title'] ?? null, 'start_date' => $d['start_date'] ?? null, 'end_date' => $d['end_date'] ?? null, 'issued_at' => iso($c['issued_at']),
        'revoked_at' => $status === 'revoked' ? iso($c['revoked_at']) : null,
        'replacement' => $status === 'superseded' ? Db::value("SELECT number FROM certificates WHERE supersedes_id = ? ORDER BY id DESC LIMIT 1", [$c['id']]) : null,
    ]];
}, null);

// ---------------------------------------------------------------- registries

$listCerts = function (string $where, array $params) use ($certOut) {
    $r = Db::paginate("c.*, CONCAT_WS(' ', sp.first_name, sp.last_name) student_name, co.name company_name, p.title",
        "FROM certificates c JOIN internships i ON i.id = c.internship_id JOIN companies co ON co.id = i.company_id JOIN postings p ON p.id = i.posting_id
         LEFT JOIN student_profiles sp ON sp.user_id = i.student_id WHERE $where",
        $params, ['c.number', 'sp.first_name', 'sp.last_name', 'co.name', 'p.title'],
        ['number' => 'c.number', 'status' => 'c.status', 'issued_at' => 'c.issued_at', 'student_name' => 'sp.first_name', 'company_name' => 'co.name', 'verify_count' => 'c.verify_count'],
        'c.id');
    $status = (string)Http::query('status', '');
    return ['certificates' => array_map(fn($c) => $certOut($c, false) + ['student_name' => $c['student_name'], 'company_name' => $c['company_name'], 'title' => $c['title']], $r['rows']),
        'total' => $r['total'], 'page' => $r['page'], 'per_page' => $r['per_page']];
};

$router->get('/admin/certificates', function () use ($listCerts) {
    $s = (string)Http::query('status', '');
    return in_array($s, ['generated', 'issued', 'revoked', 'superseded'], true) ? $listCerts('c.status = ?', [$s]) : $listCerts('1=1', []);
}, ['admin']);

$router->get('/company/certificates', function () use ($listCerts) {
    $cid = Auth::companyId();
    $s = (string)Http::query('status', '');
    return in_array($s, ['generated', 'issued', 'revoked', 'superseded'], true) ? $listCerts('i.company_id = ? AND c.status = ?', [$cid, $s]) : $listCerts('i.company_id = ?', [$cid]);
}, ['company']);
