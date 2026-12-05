<?php
declare(strict_types=1);

// /admin (overview) · /admin/users · /admin/users/<id> · /admin/logs · /admin/site
$me = require_admin();
$pdo = db();
$myId = (int)$me['id'];
$vars = ['nav' => ''];

// ---------------------------------------------------------------- one member
if (preg_match('#^/admin/users/(\d{1,9})$#', $path, $mm)) {
    $st = $pdo->prepare('SELECT u.id, u.username, u.email, u.role, u.banned_until, u.created_at, u.last_seen, u.email_verified_at, u.toribash_id, p.avatar_url FROM users u LEFT JOIN user_profiles p ON p.user_id = u.id WHERE u.id = ?');
    $st->execute([$mm[1]]);
    $t = $st->fetch() ?: not_found();
    $tid = (int)$t['id'];
    $here = '/admin/users/' . $tid;
    if ($method === 'POST') {
        check_csrf();
        $act = post_str('do');
        $self = $tid === $myId;
        $lastAdmin = $t['role'] === 'admin' && !is_banned($t) && admin_count() <= 1;
        switch ($act) {
            case 'role':
                $role = post_str('role');
                if (!in_array($role, ['user', 'artist', 'mod', 'admin'], true)) break;
                if ($self) { flash('You can’t change your own role.', 'err'); break; }
                if ($lastAdmin && $role !== 'admin') { flash('There has to be at least one admin.', 'err'); break; }
                $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$role, $tid]);
                log_action($myId, 'set_role', $t['username'], $t['role'] . ' -> ' . $role);
                flash($t['username'] . ' is now ' . $role . '.');
                break;
            case 'ban':
                $days = (int)post_str('days');
                if ($self || $lastAdmin) { flash($self ? 'You can’t ban yourself.' : 'You can’t ban the only admin.', 'err'); break; }
                $until = date('Y-m-d H:i:s', $days > 0 ? time() + min($days, 3650) * 86400 : strtotime('+50 years'));
                $pdo->prepare('UPDATE users SET banned_until = ? WHERE id = ?')->execute([$until, $tid]);
                $pdo->prepare('DELETE FROM auth_tokens WHERE user_id = ?')->execute([$tid]);
                log_action($myId, 'ban', $t['username'], 'until=' . $until . ' reason=' . post_str('reason', 200));
                flash($t['username'] . ' is banned ' . ($days > 0 ? 'for ' . min($days, 3650) . ' days.' : 'permanently.'));
                break;
            case 'unban':
                $pdo->prepare('UPDATE users SET banned_until = NULL WHERE id = ?')->execute([$tid]);
                log_action($myId, 'unban', $t['username']);
                flash($t['username'] . ' is no longer banned.');
                break;
            case 'verify':
                $pdo->prepare('UPDATE users SET email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?')->execute([$tid]);
                log_action($myId, 'verify_email_manual', $t['username']);
                flash('Email marked as verified.');
                break;
            case 'reset':
                if ($t['email'] === null) break;
                after_response(fn() => send_reset($t));
                log_action($myId, 'send_reset_link', $t['username']);
                flash('A password reset link is being sent to ' . $t['username'] . '.');
                break;
            case 'avatar':
                drop_avatar($t['avatar_url']);
                save_profile($tid, ['avatar_url' => null]);
                log_action($myId, 'remove_avatar', $t['username']);
                flash('Picture removed.');
                break;
            case 'bio':
                save_profile($tid, ['bio' => null, 'links_json' => null]);
                log_action($myId, 'clear_profile', $t['username']);
                flash('Bio and links cleared.');
                break;
            case 'delete':
                if ($self || $lastAdmin) { flash('Delete your own account from Settings.', 'err'); break; }
                if (post_str('confirm') !== $t['username']) { flash('Type the username exactly to delete the account.', 'err'); break; }
                delete_account($tid, !empty($_POST['uploads']));
                log_action($myId, 'delete_account', '#' . $tid);
                flash('Account deleted.');
                redirect('/admin/users');
        }
        redirect($here);
    }
    $packs = $pdo->prepare('SELECT id, title, approved, hidden, views, created_at FROM texture_packs WHERE author_id = ? ORDER BY created_at DESC LIMIT 30');
    $packs->execute([$tid]);
    $hist = $pdo->prepare('SELECT a.created_at, a.action, a.target, a.details, u.username FROM mod_actions a LEFT JOIN users u ON u.id = a.actor_id WHERE a.actor_id = ? OR a.target = ? ORDER BY a.id DESC LIMIT 30');
    $hist->execute([$tid, $t['username']]);
    page('admin-user', $vars + ['title' => $t['username'] . ' · Admin CP', 't' => $t, 'self' => $tid === $myId, 'packs' => $packs->fetchAll(), 'history' => $hist->fetchAll()]);
}

$tab = ['/admin' => 'overview', '/admin/users' => 'users', '/admin/logs' => 'logs', '/admin/site' => 'site', '/admin/server' => 'server'][$path] ?? null;
if ($tab === null) not_found();
$vars += ['title' => 'Admin CP', 'tab' => $tab];

// ---------------------------------------------------------------- site settings
if ($tab === 'site') {
    if ($method === 'POST') {
        check_csrf();
        $new = ['announcement' => post_str('announcement', 300), 'registration_open' => empty($_POST['registration_open']) ? '0' : '1', 'uploads_open' => empty($_POST['uploads_open']) ? '0' : '1'];
        foreach ($new as $k => $v) if ($v !== setting($k)) { save_setting($k, $v); log_action($myId, 'site_setting', $k, $v); }
        flash('Site settings saved.');
        redirect('/admin/site');
    }
    page('admin', $vars + ['mail' => (string)config('smtp.host', '') !== '', 'discord' => array_map('boolval', (array)config('discord', [])), 'siteUrl' => (string)config('site_url')]);
}

if ($method !== 'GET') not_found();
if ($tab === 'server') page('admin', $vars + ['checks' => server_check()]);

if ($tab === 'overview') {
    $one = fn(string $sql) => (int)$pdo->query($sql)->fetchColumn();
    page('admin', $vars + [
        'stats' => ['Members' => $one('SELECT COUNT(*) FROM users'), 'New this month' => $one('SELECT COUNT(*) FROM users WHERE created_at >= NOW() - INTERVAL 30 DAY'), 'Unverified' => $one('SELECT COUNT(*) FROM users WHERE email_verified_at IS NULL'),
            'Banned' => $one('SELECT COUNT(*) FROM users WHERE banned_until > NOW()'), 'Textures' => $one('SELECT COUNT(*) FROM texture_packs'), 'Waiting' => pending_count(), 'Open reports' => open_report_count(), 'Views' => $one('SELECT COALESCE(SUM(views),0) FROM texture_packs')],
        'newUsers' => $pdo->query('SELECT id, username, role, email_verified_at, created_at FROM users ORDER BY id DESC LIMIT 10')->fetchAll(),
        'newPacks' => $pdo->query('SELECT p.id, p.title, p.artist, p.approved, p.hidden, p.created_at, u.username FROM texture_packs p LEFT JOIN users u ON u.id = p.author_id ORDER BY p.created_at DESC LIMIT 10')->fetchAll(),
        'disk' => ['free' => @disk_free_space(storage_path('public')) ?: 0]]);
}

$q = get_str('q', 80);
$n = page_no();
$per = 50;
$off = ($n - 1) * $per;
if ($tab === 'users') {
    $f = in_array($_GET['f'] ?? '', ['artist', 'mod', 'admin', 'banned', 'unverified'], true) ? $_GET['f'] : 'all';
    $where = ['all' => '1=1', 'banned' => 'u.banned_until > NOW()', 'unverified' => 'u.email_verified_at IS NULL'][$f] ?? "u.role = '$f'";
    $args = [];
    if ($q !== '') { $where .= ' AND (u.username LIKE ? OR u.email LIKE ?)'; $args = [like($q), like($q)]; }
    $st = $pdo->prepare("SELECT COUNT(*) FROM users u WHERE $where");
    $st->execute($args);
    $total = (int)$st->fetchColumn();
    $st = $pdo->prepare("SELECT u.id, u.username, u.email, u.role, u.banned_until, u.email_verified_at, u.created_at, (SELECT COUNT(*) FROM texture_packs p WHERE p.author_id = u.id) AS n FROM users u WHERE $where ORDER BY u.id DESC LIMIT $per OFFSET $off");
    $st->execute($args);
    page('admin', $vars + ['rows' => $st->fetchAll(), 'total' => $total, 'pageNo' => $n, 'per' => $per, 'q' => $q, 'f' => $f]);
}
$where = '1=1';
$args = [];
if ($q !== '') { $where = '(a.action LIKE ? OR a.target LIKE ? OR u.username LIKE ?)'; $args = array_fill(0, 3, like($q)); }
$st = $pdo->prepare("SELECT COUNT(*) FROM mod_actions a LEFT JOIN users u ON u.id = a.actor_id WHERE $where");
$st->execute($args);
$total = (int)$st->fetchColumn();
$st = $pdo->prepare("SELECT a.created_at, a.action, a.target, a.details, u.username FROM mod_actions a LEFT JOIN users u ON u.id = a.actor_id WHERE $where ORDER BY a.id DESC LIMIT $per OFFSET $off");
$st->execute($args);
page('admin', $vars + ['rows' => $st->fetchAll(), 'total' => $total, 'pageNo' => $n, 'per' => $per, 'q' => $q]);
