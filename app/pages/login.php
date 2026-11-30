<?php
declare(strict_types=1);

if (current_user()) redirect('/');
$error = null;
$next = (string)($_GET['next'] ?? $_POST['next'] ?? '/');
if (!str_starts_with($next, '/') || str_starts_with($next, '//')) $next = '/';
$login = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $login = trim((string)($_POST['login'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    // Simple per-IP throttle: 10 attempts / 10 min
    $key = 'login_' . md5(client_ip());
    $tries = array_filter($_SESSION[$key] ?? [], fn($t) => $t > time() - 600);
    if (count($tries) >= 10) {
        $error = 'Too many attempts. Wait a few minutes and try again.';
    } else {
        $st = db()->prepare('SELECT id, password_hash, banned_until, email_verified_at FROM users WHERE username = ? OR email = ? LIMIT 1');
        $st->execute([$login, $login]);
        $row = $st->fetch();
        if (!$row || !password_verify($password, $row['password_hash'])) {
            $tries[] = time();
            $_SESSION[$key] = $tries;
            $error = 'Wrong username or password.';
        } elseif (empty($row['email_verified_at'])) {
            $error = 'Please verify your email address first — check your inbox for the link.';
        } elseif (!empty($row['banned_until']) && strtotime($row['banned_until']) > time()) {
            $error = 'This account is banned until ' . date('j M Y', strtotime($row['banned_until'])) . '.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$row['id'];
            unset($_SESSION[$key]);
            if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
                db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $row['id']]);
            }
            if (!empty($_POST['remember'])) {
                $sel = random_id(12);
                $val = random_id(32);
                $exp = time() + 60 * 60 * 24 * 30;
                db()->prepare('INSERT INTO auth_tokens (user_id, selector, validator_hash, expires_at, user_agent, ip) VALUES (?,?,?,?,?,?)')
                    ->execute([$row['id'], $sel, token_hash($val), date('Y-m-d H:i:s', $exp), substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), client_ip()]);
                set_cookie(REMEMBER_COOKIE, $sel . ':' . $val, $exp);
            }
            log_action((int)$row['id'], 'login', $login, 'ip=' . client_ip());
            redirect($next);
        }
    }
}

page('login', ['title' => 'Sign in', 'error' => $error, 'next' => $next, 'login' => $login]);
