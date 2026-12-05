<?php
declare(strict_types=1);

// /settings — profile, email, password, sessions, delete account. /confirm-email — link from the email-change mail.
if ($path === '/confirm-email') {
    stash_link_token('email', '/confirm-email');
    header('Cache-Control: no-store');
    $row = link_user('email', 'pending_email_hash', 'pending_email_expires');
    if ($method === 'POST' && $row) {
        check_csrf();
        $st = db()->prepare('SELECT pending_email FROM users WHERE id = ?');
        $st->execute([$row['id']]);
        $new = (string)$st->fetchColumn();
        try {
            db()->prepare('UPDATE users SET email = pending_email, email_verified_at = NOW(), pending_email = NULL, pending_email_hash = NULL, pending_email_expires = NULL, reset_token_hash = NULL, reset_expires = NULL
                           WHERE id = ? AND pending_email IS NOT NULL AND pending_email_hash = ?')->execute([$row['id'], token_hash($_SESSION['link_email']['token'])]);
            unset($_SESSION['link_email']);
            log_action((int)$row['id'], 'email_changed', $row['username']);
            flash('Your email address is now ' . $new . '.');
            redirect('/settings');
        } catch (PDOException $ex) {
            if ($ex->getCode() !== '23000') throw $ex;
            flash('That email address is used by another account.', 'err');
            redirect('/settings');
        }
    }
    page('confirm-email', ['title' => 'Confirm email', 'user' => $row]);
}

$u = require_login();
$id = (int)$u['id'];
$profile = find_user($u['username']);
$errors = [];
$form = ['bio' => (string)$profile['bio'], 'links' => implode("\n", array_map(fn($l) => $l['label'] . ' | ' . $l['url'], profile_links($profile['links_json'])))];

$hasPw = !empty($u['has_pw']);
$passwordOk = function () use ($id, $hasPw): bool {
    if (!$hasPw) return true;   // Toribash-only account: no password here, being signed in is enough
    if (!rate_ok('pwcheck|' . $id, 10, 900)) return false;
    $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $st->execute([$id]);
    return is_string($_POST['current'] ?? null) && password_verify($_POST['current'], (string)$st->fetchColumn());
};

if ($method === 'POST') {
    check_csrf();
    switch (post_str('do')) {
        case 'profile':
            $form = ['bio' => post_str('bio', 2000), 'links' => post_str('links', 4000)];
            save_profile($id, ['bio' => $form['bio'] ?: null, 'links_json' => json_encode(parse_links($form['links']), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
            log_action($id, 'profile_update', $u['username']);
            flash('Profile saved.');
            redirect('/settings');
        case 'avatar':
            if (!rate_ok('avatar|' . $id, 10, 3600)) { $errors['avatar'] = 'Too many changes. Please try again later.'; break; }
            try {
                $url = store_avatar($id, is_array($_FILES['avatar'] ?? null) && !is_array($_FILES['avatar']['name'] ?? []) ? $_FILES['avatar'] : []);
                save_profile($id, ['avatar_url' => $url]);
                drop_avatar($profile['avatar_url']);
                flash('Picture updated.');
                redirect('/settings');
            } catch (RuntimeException $ex) { $errors['avatar'] = $ex->getMessage(); }
            break;
        case 'avatar_remove':
            save_profile($id, ['avatar_url' => null]);
            drop_avatar($profile['avatar_url']);
            flash('Picture removed.');
            redirect('/settings');
        case 'email':
            if (!$hasPw) break;
            $new = post_str('email', 256);
            if (!valid_email($new)) $errors['email'] = 'That doesn’t look like an email address.';
            elseif (!$passwordOk()) $errors['email'] = 'Your current password is wrong.';
            elseif (!rate_ok('mail|' . mb_strtolower($new), 3, 3600)) $errors['email'] = 'Too many attempts. Please try again later.';
            else {
                // Same answer when the address already has an account; its owner just gets no email
                if (!user_by_email($new)) {
                    $token = random_id(32);
                    db()->prepare('UPDATE users SET pending_email = ?, pending_email_hash = ?, pending_email_expires = ? WHERE id = ?')->execute([$new, token_hash($token), date('Y-m-d H:i:s', time() + VERIFY_TTL), $id]);
                    after_response(fn() => send_mail($new, 'Confirm your new email for Toribash Texture', "Hi {$u['username']},\n\nConfirm this address to use it for your account. The link works for 24 hours.\n\nIf you didn't ask for this you can ignore this email.", 'Confirm email', site_link(url('/confirm-email', ['uid' => $id, 'token' => $token]))));
                }
                flash('We sent a confirmation link to ' . $new . '. Your old address stays until you open it.');
                redirect('/settings');
            }
            break;
        case 'password':
            if (!$hasPw) break;
            $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $again = is_string($_POST['password2'] ?? null) ? $_POST['password2'] : '';
            $errors['password'] = password_error($pw, $again);
            if (!$errors['password'] && !$passwordOk()) $errors['password'] = 'Your current password is wrong.';
            if (!$errors['password']) {
                db()->prepare('UPDATE users SET password_hash = ?, reset_token_hash = NULL, reset_expires = NULL WHERE id = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), $id]);
                db()->prepare('DELETE FROM auth_tokens WHERE user_id = ?')->execute([$id]);
                set_cookie(REMEMBER_COOKIE, '', 1);
                sign_in($id);   // keeps this session, ends the others
                log_action($id, 'password_change', $u['username'], 'ip=' . client_ip());
                flash('Password changed. Other devices have been signed out.');
                redirect('/settings');
            }
            break;
        case 'delete':
            if ($u['role'] === 'admin' && admin_count() <= 1) $errors['delete'] = 'You are the only admin. Make someone else admin first.';
            elseif (post_str('confirm') !== $u['username']) $errors['delete'] = 'Type your username exactly.';
            elseif (!$passwordOk()) $errors['delete'] = 'Your current password is wrong.';
            else {
                delete_account($id, !empty($_POST['uploads']));
                log_action(null, 'account_deleted', '#' . $id);
                set_cookie(REMEMBER_COOKIE, '', 1);
                $_SESSION = [];
                session_regenerate_id(true);
                flash('Your account has been deleted.');
                redirect('/');
            }
            break;
    }
}
$st = db()->prepare('SELECT COUNT(*) FROM texture_packs WHERE author_id = ?');
$st->execute([$id]);
$bad = array_filter($errors);
page('settings', ['title' => 'Settings', 'u' => $u, 'profile' => $profile, 'form' => $form, 'errors' => $errors, 'uploads' => (int)$st->fetchColumn(), 'nav' => ''], $bad ? 422 : 200);
