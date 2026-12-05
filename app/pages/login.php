<?php
declare(strict_types=1);

if (current_user()) redirect('/');
$error = null;
$unverified = false;
$next = safe_next($_GET['next'] ?? $_POST['next'] ?? '/');
$login = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $login = post_str('login');
    $password = (is_string($_POST['password'] ?? null) ? $_POST['password'] : '');

    // 15 wrong attempts per address, or 10 per account, in 10 minutes
    if (rate_used('login_ip|' . client_ip(), 600) >= 15 || rate_used('login|' . mb_strtolower($login), 600) >= 10) {
        $error = 'Too many attempts. Wait a few minutes and try again.';
    } else {
        $st = db()->prepare('SELECT id, password_hash, banned_until, email_verified_at FROM users WHERE username = ? OR email = ? LIMIT 1');
        $st->execute([$login, $login]);
        $row = $st->fetch();
        if (!$row || !password_verify($password, $row['password_hash'])) {
            rate_ok('login_ip|' . client_ip(), 1000, 600);
            rate_ok('login|' . mb_strtolower($login), 1000, 600);
            $error = 'Wrong username or password.';
        } elseif (empty($row['email_verified_at'])) {
            $error = 'Please verify your email address first — check your inbox for the link.';
            $unverified = true;
        } elseif (!empty($row['banned_until']) && strtotime($row['banned_until']) > time()) {
            $error = 'This account is banned until ' . date('j M Y', strtotime($row['banned_until'])) . '.';
        } else {
            if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
                db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $row['id']]);
            }
            sign_in((int)$row['id']);   // after the rehash: the session is tied to the password hash
            if (!empty($_POST['remember'])) remember_me((int)$row['id']);
            log_action((int)$row['id'], 'login', $login, 'ip=' . client_ip());
            redirect($next);
        }
    }
}

page('login', ['title' => 'Sign in', 'error' => $error, 'next' => $next, 'login' => $login, 'unverified' => $unverified]);
