<?php
declare(strict_types=1);

// Accounts: sign-in sessions, email verification, password reset.
// Token columns and format are the old site's (sha256 hex on users), so links already sent keep working.

const VERIFY_TTL = 86400;
const RESET_TTL  = 3600;

/** Start a signed-in session for a user. */
function sign_in(int $id): void {
    session_regenerate_id(true);
    $_SESSION['user_id'] = $id;
    $_SESSION['pw'] = load_user($id)['pw_v'] ?? '';   // a password change ends every other session
}

/** Sliding-window limit stored in the database. Records the hit and returns false when over the limit. */
function rate_ok(string $bucket, int $max, int $window): bool {
    $key = hash('sha256', $bucket);
    $now = time();
    if (random_int(1, 50) === 1) db()->prepare('DELETE FROM rate_hits WHERE at < ?')->execute([$now - 86400]);
    $st = db()->prepare('SELECT COUNT(*) FROM rate_hits WHERE bucket = ? AND at > ?');
    $st->execute([$key, $now - $window]);
    if ((int)$st->fetchColumn() >= $max) return false;
    db()->prepare('INSERT INTO rate_hits (bucket, at) VALUES (?, ?)')->execute([$key, $now]);
    return true;
}

/** Hits in a bucket without adding one. */
function rate_used(string $bucket, int $window): int {
    $st = db()->prepare('SELECT COUNT(*) FROM rate_hits WHERE bucket = ? AND at > ?');
    $st->execute([hash('sha256', $bucket), time() - $window]);
    return (int)$st->fetchColumn();
}

/** Run after the page has been sent, so response times don't reveal whether an account exists. */
function after_response(callable $fn): void {
    register_shutdown_function(function () use ($fn) {
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        try { $fn(); } catch (Throwable $e) { error_log('[tbt] ' . $e); }
    });
}

// ---------------------------------------------------------------- validation

function valid_email(string $s): bool { return strlen($s) <= 191 && filter_var($s, FILTER_VALIDATE_EMAIL) !== false; }

function username_error(string $s): ?string {
    if (!preg_match('/\A[A-Za-z0-9_.-]{3,30}\z/', $s)) return 'Usernames are 3–30 characters: letters, numbers, dot, dash and underscore.';
    return null;
}

function password_error(string $pw, string $again): ?string {
    if (strlen($pw) < 8) return 'The password must be at least 8 characters.';
    // bcrypt ignores everything after 72 bytes and refuses NUL
    if (strlen($pw) > 72 || str_contains($pw, "\0")) return 'That password is too long.';
    if ($pw !== $again) return 'The two passwords don’t match.';
    return null;
}

// ---------------------------------------------------------------- lookups / tokens

function user_by_email(string $email): ?array {
    $st = db()->prepare('SELECT id, username, email, email_verified_at FROM users WHERE email = ? LIMIT 1');
    $st->execute([$email]);
    return $st->fetch() ?: null;
}

function username_taken(string $name): bool {
    $st = db()->prepare('SELECT 1 FROM users WHERE username = ? LIMIT 1');
    $st->execute([$name]);
    return (bool)$st->fetchColumn();
}

function send_verification(array $u): void {
    $token = random_id(32);
    db()->prepare('UPDATE users SET email_verify_token_hash = ?, email_verify_expires = ? WHERE id = ?')
        ->execute([token_hash($token), date('Y-m-d H:i:s', time() + VERIFY_TTL), $u['id']]);
    send_mail($u['email'], 'Verify your email for Toribash Texture',
        "Hi {$u['username']},\n\nConfirm your email address to start using your account. The link works for 24 hours.",
        'Verify email', site_link(url('/verify-email', ['uid' => $u['id'], 'token' => $token])));
}

function send_reset(array $u): void {
    $token = random_id(32);
    db()->prepare('UPDATE users SET reset_token_hash = ?, reset_expires = ? WHERE id = ?')
        ->execute([token_hash($token), date('Y-m-d H:i:s', time() + RESET_TTL), $u['id']]);
    send_mail($u['email'], 'Reset your Toribash Texture password',
        "Hi {$u['username']},\n\nUse this link to choose a new password. It works for 1 hour.\n\nIf you didn't ask for this you can ignore this email.",
        'Choose a new password', site_link(url('/reset-password', ['uid' => $u['id'], 'token' => $token])));
    log_action((int)$u['id'], 'password_reset_requested', $u['username'], 'ip=' . client_ip());
}

/** Someone tried to register with an address that already has an account. */
function send_already_registered(array $u): void {
    send_mail($u['email'], 'You already have a Toribash Texture account',
        "Hi {$u['username']},\n\nSomeone (probably you) tried to create an account with this email address, but it already has one: {$u['username']}.\n\nIf you can't get in, choose a new password. If this wasn't you, ignore this email.",
        'Reset password', site_link('/forgot-password'));
}

/** Link tokens are moved into the session so they don't stay in the address bar, history or "next" links. */
function stash_link_token(string $name, string $path): void {
    if (!isset($_GET['uid'], $_GET['token']) || !is_string($_GET['uid']) || !is_string($_GET['token'])) return;
    $_SESSION['link_' . $name] = ['uid' => (int)$_GET['uid'], 'token' => trim($_GET['token'])];
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: no-store');
    redirect($path);
}

/** The user behind the stashed token, or null when it is missing, wrong or expired. */
function link_user(string $name, string $hashCol, string $expCol): ?array {
    $l = $_SESSION['link_' . $name] ?? null;
    if (!$l) return null;
    $st = db()->prepare("SELECT id, username, email, email_verified_at FROM users WHERE id = ? AND $hashCol = ? AND $expCol > ? LIMIT 1");
    $st->execute([$l['uid'], token_hash($l['token']), date('Y-m-d H:i:s')]);
    return $st->fetch() ?: null;
}
