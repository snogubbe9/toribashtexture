<?php
declare(strict_types=1);

// /report/<id> — report a texture (guests allowed, rate limited)
$p = find_pack($m[1]);
if (!$p) not_found();
$u = current_user();
$sent = false; $error = null;
$form = ['reason' => '', 'details' => '', 'original_url' => ''];

if ($method === 'POST') {
    check_csrf();
    $form = ['reason' => (string)($_POST['reason'] ?? ''), 'details' => trim(mb_substr((string)($_POST['details'] ?? ''), 0, 2000)),
             'original_url' => trim(mb_substr((string)($_POST['original_url'] ?? ''), 0, 255))];
    $recent = array_filter($_SESSION['reports'] ?? [], fn($t) => $t > time() - 3600);
    if (!isset(REPORT_REASONS[$form['reason']])) $error = 'Please pick a reason.';
    elseif ($form['reason'] === 'other' && mb_strlen($form['details']) < 10) $error = 'Please describe the problem.';
    elseif ($form['original_url'] !== '' && !preg_match('#^https?://#i', $form['original_url'])) $error = 'The original link should start with http:// or https://';
    elseif (count($recent) >= 5) $error = 'You have sent several reports recently — please wait a bit.';
    if (!$error && ($_POST['website'] ?? '') !== '') $sent = true;   // honeypot: pretend success for bots
    if (!$error && !$sent) {
        db()->prepare('INSERT INTO reports (reporter_id, pack_id, reason, details, original_url) VALUES (?,?,?,?,?)')
            ->execute([$u['id'] ?? null, $p['id'], $form['reason'], $form['details'] ?: null, $form['original_url'] ?: null]);
        $recent[] = time(); $_SESSION['reports'] = $recent;
        log_action($u ? (int)$u['id'] : null, 'report', $p['id'], 'reason=' . $form['reason']);
        $sent = true;
        // tell staff after the page is sent
        register_shutdown_function(function () use ($p, $form, $u) {
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            discord_post('mod_reports', '🚩 **New report** — ' . site_link('/mod?tab=reports'), [
                'title' => ($p['title'] ?: $p['id']), 'url' => site_link('/texture/' . $p['id']),
                'fields' => [['name' => 'Reason', 'value' => REPORT_REASONS[$form['reason']], 'inline' => true],
                             ['name' => 'By', 'value' => $u['username'] ?? 'guest', 'inline' => true]],
                'description' => $form['details'] ? mb_strimwidth($form['details'], 0, 300, '…') : null,
            ]);
        });
    }
}
page('report', ['title' => 'Report ' . ($p['title'] ?: 'texture'), 'p' => $p, 'sent' => $sent, 'error' => $error, 'form' => $form]);
