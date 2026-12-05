<?php
declare(strict_types=1);

// /verify-email — confirm an address from the emailed link, or request a new link.
// Confirming takes a click (POST): mail scanners that open links must not verify anyone.
stash_link_token('verify', '/verify-email');
header('Cache-Control: no-store');

$error = null; $sent = false;
$u = link_user('verify', 'email_verify_token_hash', 'email_verify_expires');
$expired = !$u && isset($_SESSION['link_verify']);

if ($method === 'POST') {
    check_csrf();
    if (($_POST['do'] ?? '') === 'confirm') {
        if ($u) {
            db()->prepare('UPDATE users SET email_verified_at = COALESCE(email_verified_at, NOW()), email_verify_token_hash = NULL, email_verify_expires = NULL WHERE id = ?')
                ->execute([$u['id']]);
            unset($_SESSION['link_verify']);
            log_action((int)$u['id'], 'email_verified', $u['username']);
            flash('Your email is verified — you can sign in now.');
            redirect('/login');
        }
    } else {
        $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
        if (!valid_email($email)) $error = 'That doesn’t look like an email address.';
        elseif (!rate_ok('mail_ip|' . client_ip(), 10, 3600)) $error = 'Too many attempts. Please try again later.';
        else {
            $row = user_by_email($email);
            if ($row && empty($row['email_verified_at']) && rate_ok('mail|' . mb_strtolower($row['email']), 3, 3600)) {
                after_response(fn() => send_verification($row));
            }
            unset($_SESSION['link_verify']);
            $u = null; $expired = false; $sent = true;
        }
    }
}

page('verify-email', ['title' => 'Verify email', 'error' => $error, 'sent' => $sent, 'user' => $u, 'expired' => $expired]);
