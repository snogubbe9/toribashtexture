<?php
declare(strict_types=1);

if (current_user()) redirect('/');
$error = null; $sent = false;
$form = ['username' => '', 'email' => ''];

$closed = setting('registration_open') !== '1';

if ($method === 'POST' && !$closed) {
    check_csrf();
    foreach ($form as $k => $_) $form[$k] = is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
    $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $again = is_string($_POST['password2'] ?? null) ? $_POST['password2'] : '';

    if (($_POST['website'] ?? '') !== '') $sent = true;   // honeypot: pretend success for bots
    else {
        $error = username_error($form['username']);
        if (!$error && !valid_email($form['email'])) $error = 'That doesn’t look like an email address.';
        $error ??= password_error($pw, $again);
        if (!$error && empty($_POST['rules'])) $error = 'Please accept the rules.';
        if (!$error && !rate_ok('register_ip|' . client_ip(), 10, 3600)) $error = 'Too many attempts. Please try again later.';
        if (!$error && username_taken($form['username'])) $error = 'That username is taken.';
        if (!$error) {
            $hash = password_hash($pw, PASSWORD_DEFAULT);
            // An address that already has an account gets the same page; its owner is told by email.
            $existing = user_by_email($form['email']);
            if (!$existing) {
                try {
                    db()->prepare("INSERT INTO users (username, email, password_hash, role) VALUES (?,?,?,'user')")
                        ->execute([$form['username'], $form['email'], $hash]);
                    $new = ['id' => (int)db()->lastInsertId(), 'username' => $form['username'], 'email' => $form['email']];
                    log_action($new['id'], 'register', $new['username'], 'ip=' . client_ip());
                    after_response(fn() => send_verification($new));
                } catch (PDOException $ex) {
                    if ($ex->getCode() !== '23000') throw $ex;
                    $error = 'That username or email was just taken. Please try again.';
                }
            } elseif (rate_ok('mail|' . mb_strtolower($existing['email']), 3, 3600)) {
                after_response(fn() => send_already_registered($existing));
            }
            $sent = !$error;
        }
    }
}

page('register', ['title' => 'Create account', 'error' => $error, 'sent' => $sent, 'form' => $form, 'closed' => $closed]);
