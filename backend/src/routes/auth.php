<?php
declare(strict_types=1);

use App\{Audit, Auth, Db, Domain, Http, Mailer, Notify, Router, Settings};
use function App\{client_ip, fail, now, str};

/** @var Router $router */

$me = function (): ?array {
    $u = Auth::user();
    if (!$u) return null;
    $out = [
        'id' => $u['id'], 'email' => $u['email'], 'name' => $u['name'], 'role' => $u['role'],
        'email_verified' => (bool)$u['email_verified_at'],
    ];
    if ($u['role'] === 'company' && $u['company_id']) {
        $c = Db::one("SELECT id, name, status, status_reason, logo_file_id FROM companies WHERE id = ?", [$u['company_id']]);
        $out['company'] = ['id' => (int)$c['id'], 'name' => $c['name'], 'status' => $c['status'], 'status_reason' => $c['status_reason'], 'logo' => $c['logo_file_id'] ? (int)$c['logo_file_id'] : null];
    }
    if ($u['role'] === 'student') {
        $p = Db::one("SELECT * FROM student_profiles WHERE user_id = ?", [$u['id']]);
        $i = Db::one("SELECT id, status FROM internships WHERE student_id = ? AND status NOT IN ('cancelled') ORDER BY id DESC LIMIT 1", [$u['id']]);
        $out['student'] = [
            'completeness' => Domain::completeness($p)['percent'],
            'photo' => $p && $p['photo_file_id'] ? (int)$p['photo_file_id'] : null,
            'internship' => $i ? ['id' => (int)$i['id'], 'status' => $i['status']] : null,
        ];
    }
    if ($u['role'] === 'mentor') {
        $s = Db::one("SELECT s.id, s.designation, s.availability, c.name company_name, c.logo_file_id FROM staff s JOIN companies c ON c.id = s.company_id WHERE s.id = ?", [$u['staff_id']]);
        $out['mentor'] = ['staff_id' => (int)$s['id'], 'designation' => $s['designation'], 'availability' => $s['availability'],
            'company_name' => $s['company_name'], 'company_logo' => $s['logo_file_id'] ? (int)$s['logo_file_id'] : null];
    }
    $out['unread_notifications'] = (int)Db::value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL", [$u['id']]);
    $out['unread_messages'] = \App\Messages::unread($u);
    return $out;
};

$sendVerification = function (int $userId, string $email, string $name): void {
    $token = bin2hex(random_bytes(24));
    Db::update('users', ['verify_token' => hash('sha256', $token), 'verify_expires' => gmdate('Y-m-d H:i:s', time() + 86400)], 'id = ?', [$userId]);
    Mailer::send($email, $name, 'Verify your InternFinder email', 'Please confirm your email address. The link is valid for 24 hours.', "/verify-email?token=$token");
};

$router->get('/meta', function () {
    return ['settings' => [
        'student_registration_open' => Settings::bool('student_registration_open'),
        'company_registration_open' => Settings::bool('company_registration_open'),
    ]];
}, null);

$router->get('/auth/me', function () use ($me) {
    return ['user' => $me()];
}, null);

$router->post('/auth/register', function () use ($me, $sendVerification) {
    $in = Http::input();
    $role = $in['role'] ?? '';
    \App\RateLimit::hit('register:' . client_ip(), 10, 3600);
    if (!in_array($role, ['student', 'company'], true)) fail('Choose whether you are a student or a company.');
    if ($role === 'student' && !Settings::bool('student_registration_open')) fail('Student registration is currently closed.', 403);
    if ($role === 'company' && !Settings::bool('company_registration_open')) fail('Company registration is currently closed.', 403);

    $email = strtolower((string)str($in, 'email', 190, true));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Enter a valid email address.');
    $name = str($in, 'name', 150, true, 'Your name');
    $password = (string)($in['password'] ?? '');
    Auth::validatePassword($password);
    if (Db::value("SELECT 1 FROM users WHERE email = ?", [$email])) fail('An account with this email already exists. Try signing in or resetting your password.');

    $companyName = $regNo = null;
    if ($role === 'company') {
        $companyName = str($in, 'company_name', 190, true, 'Company name');
        $regNo = str($in, 'registration_no', 80, true, 'Business registration number');
        if (Db::value("SELECT 1 FROM companies WHERE registration_no = ?", [$regNo])) {
            fail('A company with this registration number is already registered. Please contact support.');
        }
    }

    $requireVerify = Settings::bool('require_email_verification');
    // Spec A: a student email outside the institution domains waits for admin approval.
    $domains = array_filter(array_map(fn($d) => strtolower(trim($d, " \t@")), explode(',', (string)Settings::get('student_email_domains'))));
    $pending = $role === 'student' && $domains && !array_filter($domains, fn($d) => str_ends_with($email, '@' . $d) || str_ends_with($email, '.' . $d));
    $uid = Db::tx(function () use ($email, $password, $role, $name, $companyName, $regNo, $in, $requireVerify, $pending) {
        $uid = Db::insert('users', [
            'email' => $email, 'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'role' => $role, 'name' => $name,
            'status' => $pending ? 'pending' : 'active', 'created_at' => now(), 'email_verified_at' => $requireVerify ? null : now(),
        ]);
        if ($role === 'student') {
            $parts = preg_split('/\s+/', $name, 2);
            Db::insert('student_profiles', ['user_id' => $uid, 'first_name' => $parts[0], 'last_name' => $parts[1] ?? null, 'updated_at' => now()]);
        } else {
            $cid = Db::insert('companies', [
                'owner_user_id' => $uid, 'name' => $companyName, 'registration_no' => $regNo,
                'industry' => str($in, 'industry', 120), 'city' => str($in, 'city', 120), 'status' => 'pending', 'created_at' => now(),
            ]);
            Notify::role('admin', 'company', "New company registered: $companyName", 'Review the company details and verify or reject it.', '/admin/companies');
            Audit::log('company_registered', 'company', $cid, null, ['name' => $companyName], ['id' => $uid, 'role' => 'company']);
        }
        return $uid;
    });
    Audit::log('register', 'user', $uid, null, ['role' => $role, 'email' => $email, 'pending' => $pending], ['id' => $uid, 'role' => $role]);
    if ($pending) {
        Notify::role('admin', 'user', "Student waiting for approval: $name", "$email is not an institution email address.", '/admin/users?status=pending');
        if ($requireVerify) $sendVerification($uid, $email, $name);
        return ['user' => null, 'pending' => true, 'message' => 'Account created. Your email is not an institution address, so an administrator will review your account. We will email you when it is approved.'];
    }

    if ($requireVerify) {
        $sendVerification($uid, $email, $name);
        return ['user' => null, 'message' => 'Account created. Check your email to verify your address, then sign in.'];
    }
    Auth::login(['id' => $uid]);
    return ['user' => $me(), 'message' => 'Welcome to InternFinder!'];
}, null);

$router->post('/auth/login', function () use ($me) {
    $in = Http::input();
    $email = strtolower(trim((string)($in['email'] ?? '')));
    $password = (string)($in['password'] ?? '');
    if ($email === '' || $password === '') fail('Enter your email and password.');
    // Per-IP limit on top of the per-account lockout (stops guessing across many accounts).
    \App\RateLimit::hit('login:' . client_ip(), 30, 900, 'Too many sign-in attempts from your network. Wait 15 minutes and try again.');

    $u = Db::one("SELECT * FROM users WHERE email = ? AND deleted_at IS NULL", [$email]);
    $generic = 'Incorrect email or password.';
    if (!$u) {
        password_verify($password, '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG'); // timing
        fail($generic, 401);
    }
    if ($u['locked_until'] && strtotime($u['locked_until'] . ' UTC') > time()) {
        $mins = (int)ceil((strtotime($u['locked_until'] . ' UTC') - time()) / 60);
        fail("Too many failed attempts. Try again in $mins minute(s) or reset your password.", 423);
    }
    if (!password_verify($password, $u['password_hash'])) {
        $attempts = (int)$u['failed_attempts'] + 1;
        $data = ['failed_attempts' => $attempts];
        if ($attempts >= Settings::int('max_failed_logins')) {
            $data['locked_until'] = gmdate('Y-m-d H:i:s', time() + Settings::int('lockout_minutes') * 60);
            $data['failed_attempts'] = 0;
            Audit::log('account_locked', 'user', $u['id'], null, null, ['id' => (int)$u['id'], 'role' => $u['role']]);
        }
        Db::update('users', $data, 'id = ?', [$u['id']]);
        fail($generic, 401);
    }
    if ($u['status'] === 'pending') fail('Your account is waiting for administrator approval. We will email you when it is approved.', 403);
    if ($u['status'] !== 'active') fail('This account has been disabled. Please contact support.', 403);
    if (!$u['email_verified_at'] && Settings::bool('require_email_verification')) {
        fail('Please verify your email address first. Check your inbox for the link.', 403, ['code' => 'unverified']);
    }
    Db::update('users', ['failed_attempts' => 0, 'locked_until' => null, 'last_login_at' => now()], 'id = ?', [$u['id']]);
    Auth::login($u);
    Audit::log('login', 'user', $u['id']);
    return ['user' => $me()];
}, null);

$router->post('/auth/logout', function () {
    Audit::log('logout', 'user', Auth::user()['id'] ?? null);
    Auth::logout();
    return [];
}, null);

$router->post('/auth/forgot', function () {
    \App\RateLimit::hit('forgot:' . client_ip(), 5, 900);
    $email = strtolower(trim((string)(Http::input()['email'] ?? '')));
    $u = $email ? Db::one("SELECT id, name, email FROM users WHERE email = ? AND deleted_at IS NULL AND status = 'active'", [$email]) : null;
    if ($u) {
        $token = bin2hex(random_bytes(24));
        Db::update('users', ['reset_token' => hash('sha256', $token), 'reset_expires' => gmdate('Y-m-d H:i:s', time() + 3600)], 'id = ?', [$u['id']]);
        Mailer::send($u['email'], (string)$u['name'], 'Reset your InternFinder password', 'Use the link below to choose a new password. It is valid for 1 hour. If you did not ask for this, ignore this email.', "/reset-password?token=$token");
        Audit::log('password_reset_requested', 'user', $u['id'], null, null, ['id' => (int)$u['id'], 'role' => null]);
    }
    return ['message' => 'If an account exists for that email, a reset link has been sent.'];
}, null);

$router->post('/auth/reset', function () {
    $in = Http::input();
    $token = (string)($in['token'] ?? '');
    $password = (string)($in['password'] ?? '');
    $u = $token ? Db::one("SELECT id FROM users WHERE reset_token = ? AND reset_expires > ?", [hash('sha256', $token), now()]) : null;
    if (!$u) fail('This reset link is invalid or has expired. Request a new one.');
    Auth::validatePassword($password);
    // password_changed_at signs out every existing session (spec: all sessions logged out after reset)
    Db::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'reset_token' => null, 'reset_expires' => null,
        'password_changed_at' => now(), 'failed_attempts' => 0, 'locked_until' => null], 'id = ?', [$u['id']]);
    Audit::log('password_reset', 'user', $u['id'], null, null, ['id' => (int)$u['id'], 'role' => null]);
    return ['message' => 'Your password has been changed. Please sign in.'];
}, null);

$router->post('/auth/verify', function () {
    $token = (string)(Http::input()['token'] ?? '');
    $u = $token ? Db::one("SELECT id FROM users WHERE verify_token = ? AND verify_expires > ?", [hash('sha256', $token), now()]) : null;
    if (!$u) fail('This verification link is invalid or has expired. Sign in and request a new one.');
    Db::update('users', ['email_verified_at' => now(), 'verify_token' => null, 'verify_expires' => null], 'id = ?', [$u['id']]);
    return ['message' => 'Email verified. You can sign in now.'];
}, null);

$router->post('/auth/resend-verification', function () use ($sendVerification) {
    $u = Auth::user();
    if ($u['email_verified_at']) return ['message' => 'Your email is already verified.'];
    $sendVerification($u['id'], $u['email'], (string)$u['name']);
    return ['message' => 'Verification email sent.'];
});

$router->post('/auth/change-password', function () {
    $in = Http::input();
    $u = Db::one("SELECT id, password_hash FROM users WHERE id = ?", [Auth::id()]);
    if (!password_verify((string)($in['current_password'] ?? ''), $u['password_hash'])) fail('Your current password is incorrect.');
    $new = (string)($in['new_password'] ?? '');
    Auth::validatePassword($new);
    Db::update('users', ['password_hash' => password_hash($new, PASSWORD_DEFAULT), 'password_changed_at' => now()], 'id = ?', [$u['id']]);
    Auth::login(['id' => $u['id']]); // keep this session, other sessions are signed out
    Audit::log('password_changed', 'user', $u['id']);
    return ['message' => 'Password updated.'];
});

// ---------------------------------------------------------------- shared: notifications & files

$router->get('/notifications', function () {
    $uid = Auth::id();
    $rows = Db::all("SELECT id, type, title, body, link, read_at, created_at FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 100", [$uid]);
    return [
        'notifications' => array_map(fn($r) => ['id' => (int)$r['id'], 'type' => $r['type'], 'title' => $r['title'], 'body' => $r['body'],
            'link' => $r['link'], 'read' => (bool)$r['read_at'], 'created_at' => App\iso($r['created_at'])], $rows),
        'unread' => (int)Db::value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL", [$uid]),
    ];
});

$router->post('/notifications/read', function () {
    $id = (int)(Http::input()['id'] ?? 0);
    if ($id) Db::exec("UPDATE notifications SET read_at = ? WHERE id = ? AND user_id = ? AND read_at IS NULL", [now(), $id, Auth::id()]);
    else Db::exec("UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL", [now(), Auth::id()]);
    return [];
});

$router->get('/files/{id}', function ($p) {
    App\Files::serve((int)$p['id']);
    return null;
}, null);
