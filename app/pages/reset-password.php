<?php
declare(strict_types=1);

// /reset-password — choose a new password from the emailed link
stash_link_token('reset', '/reset-password');
header('Cache-Control: no-store');

$error = null;
$u = link_user('reset', 'reset_token_hash', 'reset_expires');

if ($method === 'POST' && $u) {
    check_csrf();
    $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $again = is_string($_POST['password2'] ?? null) ? $_POST['password2'] : '';
    $error = password_error($pw, $again);
    if (!$error) {
        // Opening the link proves the address, so it also counts as verified. The token condition makes it single use.
        $st = db()->prepare('UPDATE users SET password_hash = ?, reset_token_hash = NULL, reset_expires = NULL,
                                    email_verified_at = COALESCE(email_verified_at, NOW()), email_verify_token_hash = NULL, email_verify_expires = NULL
                             WHERE id = ? AND reset_token_hash = ?');
        $st->execute([password_hash($pw, PASSWORD_DEFAULT), $u['id'], token_hash($_SESSION['link_reset']['token'])]);
        if ($st->rowCount() === 1) {
            db()->prepare('DELETE FROM auth_tokens WHERE user_id = ?')->execute([$u['id']]);
            set_cookie(REMEMBER_COOKIE, '', 1);
            unset($_SESSION['link_reset'], $_SESSION['user_id'], $_SESSION['pw']);
            session_regenerate_id(true);
            log_action((int)$u['id'], 'password_reset', $u['username'], 'ip=' . client_ip());
            flash('Your password is changed. Sign in with the new one.');
            redirect('/login');
        }
        $u = null;
    }
}

page('reset-password', ['title' => 'Choose a new password', 'error' => $error, 'user' => $u]);
