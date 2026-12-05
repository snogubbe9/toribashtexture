<?php
declare(strict_types=1);

// Toribash accounts. The site sits on a toribash.com subdomain, so browsers send it the forum's login cookies.
// The forum's texture_whoami.php (deploy/forum/) says whose cookies they are; this site keeps no passwords.
// Signing in and out happens on the forum. Results are kept in the session and checked again every few minutes.

const TB_RECHECK = 600;

function tb_enabled(): bool {
    return (string)config('toribash.whoami_url', '') !== '' && tb_key() !== '';
}

function tb_key(): string {
    static $k = null;
    return $k ??= (function () {
        $s = trim((string)@file_get_contents(TBT_ETC . '/toribash.key'));
        return strlen($s) >= 32 ? $s : '';
    })();
}

/** The forum's own login cookies (session, remembered user and password). Empty when there are none. */
function tb_forum_cookies(): string {
    // set in our config, or else the forum's own (COOKIE_PREFIX in its includes/config.php)
    $prefix = (string)config('toribash.cookie_prefix', '') ?: (string)(forum_config()['Misc']['cookieprefix'] ?? 'bb');
    $out = [];
    foreach (['sessionhash', 'userid', 'password'] as $n) {
        $v = $_COOKIE[$prefix . $n] ?? null;
        if (is_string($v) && $v !== '' && strlen($v) < 200) $out[] = $prefix . $n . '=' . rawurlencode($v);
    }
    return implode('; ', $out);
}

/** Ask the forum who owns these cookies. ['uid' => 0, ...] = nobody signed in, null = no answer. */
function tb_whoami(string $cookies): ?array {
    if (!function_exists('curl_init')) return null;
    $time = (string)time();
    $ip = client_ip();
    $ua = (string)substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
    $ch = curl_init((string)config('toribash.whoami_url'));
    $head = [];
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 4, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => ['Cookie: ' . $cookies, 'X-Texture-Time: ' . $time, 'X-Texture-IP: ' . $ip, 'X-Texture-UA: ' . $ua,
            'X-Texture-Sig: ' . hash_hmac('sha256', $time . "\n" . $ip . "\n" . $ua . "\n" . $cookies, tb_key())],
        CURLOPT_HEADERFUNCTION => function ($c, $line) use (&$head) {
            if (stripos($line, 'X-Texture-Sig:') === 0) $head['sig'] = trim(substr($line, 14));
            return strlen($line);
        },
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if (!is_string($body) || $code !== 200 || !hash_equals(hash_hmac('sha256', $body, tb_key()), (string)($head['sig'] ?? ''))) {
        error_log('[tbt] forum whoami failed: HTTP ' . $code);
        return null;
    }
    $d = json_decode($body, true);
    if (!is_array($d) || abs(time() - (int)($d['time'] ?? 0)) > 60) return null;
    return ['uid' => max(0, (int)($d['uid'] ?? 0)), 'name' => trim((string)($d['name'] ?? '')), 'banned' => !empty($d['banned']),
            'logouthash' => (string)($d['logouthash'] ?? '')];
}

/** Match this visitor's session to their forum login. Called on every request; asks the forum only now and then. */
function tb_sync(): void {
    $cookies = tb_forum_cookies();
    $hash = $cookies === '' ? '' : hash('sha256', $cookies . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    $known = $_SESSION['tb'] ?? null;
    if (is_array($known) && hash_equals($known['h'], $hash) && time() - $known['at'] < TB_RECHECK) return;

    $who = $hash === '' ? ['uid' => 0, 'name' => '', 'banned' => false, 'logouthash' => ''] : tb_whoami($cookies);
    if ($who === null) {   // forum didn't answer: keep things as they are, try again in a minute
        $_SESSION['tb'] = ['h' => $hash, 'at' => time() - TB_RECHECK + 60, 'who' => $known['who'] ?? null];
        return;
    }
    $_SESSION['tb'] = ['h' => $hash, 'at' => time(), 'who' => $who];
    $wanted = 0;
    if ($who['uid'] > 0 && !$who['banned'] && $who['name'] !== '' && mb_strlen($who['name']) <= 50 && !no_database()) {
        $u = user_by_toribash($who['uid']);
        if ($u) tb_sync_name($u, $who['name']);
        $wanted = $u ? (int)$u['id'] : tb_create($who['uid'], $who['name']);
    }
    if ((int)($_SESSION['user_id'] ?? 0) === $wanted) return;
    if ($wanted) sign_in($wanted);
    else { unset($_SESSION['user_id'], $_SESSION['pw']); session_regenerate_id(true); }
}

/** What the forum said about this visitor at the last check (also without a database). */
function tb_who(): ?array {
    $w = $_SESSION['tb']['who'] ?? null;
    return is_array($w) && $w['uid'] > 0 ? $w : null;
}

function tb_login_url(string $next = '/'): string {
    return url((string)config('toribash.login_url', 'https://forum.toribash.com/login.php'), ['url' => site_link($next)]);
}

function tb_logout_url(): string {
    $hash = (string)(tb_who()['logouthash'] ?? '');
    return url((string)config('toribash.logout_url', 'https://forum.toribash.com/login.php'), ['do' => 'logout', 'logouthash' => $hash, 'url' => site_link('/')]);
}

function user_by_toribash(int $tbId): ?array {
    $st = db()->prepare('SELECT id, username, banned_until FROM users WHERE toribash_id = ? LIMIT 1');
    $st->execute([$tbId]);
    return $st->fetch() ?: null;
}

/** A name held by an account from the old site (no Toribash link) is moved aside, so forum names always fit. */
function tb_free_name(string $name): void {
    $st = db()->prepare('SELECT id FROM users WHERE username = ? AND toribash_id IS NULL LIMIT 1');
    $st->execute([$name]);
    $old = (int)$st->fetchColumn();
    if ($old) db()->prepare('UPDATE users SET username = ? WHERE id = ?')->execute([mb_substr($name, 0, 36) . '-old' . $old, $old]);
}

/** Keep the username in step with the forum when it changes there. */
function tb_sync_name(array $u, string $name): void {
    if ($u['username'] === $name) return;
    tb_free_name($name);
    if (username_taken($name)) return;   // another forum account still has it here; it moves when that one signs in
    try {
        db()->prepare('UPDATE users SET username = ? WHERE id = ?')->execute([$name, $u['id']]);
        // their uploads credited to the old name follow along
        db()->prepare('UPDATE texture_packs SET artist = ? WHERE author_id = ? AND artist = ?')->execute([$name, $u['id'], $u['username']]);
        log_action((int)$u['id'], 'rename_from_forum', $name, 'was ' . $u['username']);
    } catch (PDOException $ex) {
        if ($ex->getCode() !== '23000') throw $ex;
    }
}

/** Account for a forum user, made the first time they visit. */
function tb_create(int $tbId, string $name): int {
    // Names listed in the config take over their account from the old site (same name, no Toribash link yet)
    if (in_array(mb_strtolower($name), array_map('mb_strtolower', (array)config('toribash.claim_old', [])), true)) {
        $st = db()->prepare('SELECT id FROM users WHERE username = ? AND toribash_id IS NULL LIMIT 1');
        $st->execute([$name]);
        $old = (int)$st->fetchColumn();
        if ($old) {
            db()->prepare('UPDATE users SET toribash_id = ? WHERE id = ? AND toribash_id IS NULL')->execute([$tbId, $old]);
            if ($existing = user_by_toribash($tbId)) {
                log_action((int)$existing['id'], 'claim_old_account', $name, 'forum #' . $tbId);
                return (int)$existing['id'];
            }
        }
    }
    tb_free_name($name);
    foreach ([$name, mb_substr($name, 0, 40) . '-' . $tbId] as $try) {
        try {
            db()->prepare("INSERT INTO users (username, email, password_hash, role, email_verified_at, toribash_id) VALUES (?, NULL, '', 'user', NOW(), ?)")
                ->execute([$try, $tbId]);
            $id = (int)db()->lastInsertId();
            log_action($id, 'register_toribash', $try, 'forum #' . $tbId . '; ip=' . client_ip());
            return $id;
        } catch (PDOException $ex) {
            if ($ex->getCode() !== '23000') throw $ex;
            if ($existing = user_by_toribash($tbId)) return (int)$existing['id'];   // two requests at once
        }
    }
    throw new RuntimeException('Could not create an account for forum user #' . $tbId);
}

/** Remember-me cookie for 30 days (password accounts). */
function remember_me(int $userId): void {
    $sel = random_id(12);
    $val = random_id(32);
    $exp = time() + 60 * 60 * 24 * 30;
    db()->prepare('INSERT INTO auth_tokens (user_id, selector, validator_hash, expires_at, user_agent, ip) VALUES (?,?,?,?,?,?)')
        ->execute([$userId, $sel, token_hash($val), date('Y-m-d H:i:s', $exp), (string)substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), client_ip()]);
    set_cookie(REMEMBER_COOKIE, $sel . ':' . $val, $exp);
}

/** "next" values must stay on this site. */
function safe_next($next): string {
    if (!is_string($next) || !str_starts_with($next, '/') || str_starts_with($next, '//') || strpos($next, '\\') !== false) return '/';
    return $next;
}
