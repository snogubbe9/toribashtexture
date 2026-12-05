<?php
declare(strict_types=1);

// /login with Toribash accounts: signing in happens on the forum, which sends people back here afterwards.
header('Cache-Control: no-store');
$next = safe_next($_GET['next'] ?? '/');
if (current_user()) redirect($next);

$who = tb_who();
if ($who && ($who['banned'] || no_database())) page('toribash-status', ['title' => 'Sign in', 'who' => $who]);

unset($_SESSION['tb']);   // ask the forum again when they come back
redirect(tb_login_url(no_database() ? '/login' : $next));
