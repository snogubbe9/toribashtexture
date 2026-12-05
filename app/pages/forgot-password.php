<?php
declare(strict_types=1);

$error = null; $sent = false; $email = '';

if ($method === 'POST') {
    check_csrf();
    $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    if (!valid_email($email)) $error = 'That doesn’t look like an email address.';
    elseif (!rate_ok('mail_ip|' . client_ip(), 10, 3600)) $error = 'Too many attempts. Please try again later.';
    else {
        // Same answer whether or not the account exists
        $row = user_by_email($email);
        if ($row && rate_ok('mail|' . mb_strtolower($row['email']), 3, 3600)) after_response(fn() => send_reset($row));
        $sent = true;
    }
}

page('forgot-password', ['title' => 'Reset password', 'error' => $error, 'sent' => $sent, 'email' => $email]);
