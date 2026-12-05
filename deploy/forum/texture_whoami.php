<?php
/**
 * Who is signed in? For texture.toribash.com.
 *
 * Goes in the forum root, next to global.php. Only the texture site's server calls this, never a browser.
 * It forwards the visitor's forum cookies, browser (user agent) and IP, signed with a key both sites share.
 * The forum then runs its normal session check as if the visitor had opened a forum page, and this answers with:
 *   {"uid":123,"name":"someone","banned":false,"logouthash":"...","time":1767225600}   (uid 0 = not signed in)
 * The answer is signed with the same key. Nothing else from the forum is shared.
 *
 * Request headers: X-Texture-Time (unix time), X-Texture-IP, X-Texture-UA, X-Texture-Sig =
 *   hex hmac-sha256(key, time . "\n" . ip . "\n" . ua . "\n" . cookie header)
 *
 * Setup: put the shared key (one long random line) in TEXTURE_LOGIN_KEY_FILE, outside the web root, readable by
 * PHP. The texture site gets the same line in its toribash.key.
 */

define('TEXTURE_LOGIN_KEY_FILE', '/var/www/forum.toribash.com/texture_login.key');

header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');

function texture_refuse($code)
{
    header('HTTP/1.1 ' . $code . ' Refused');
    exit('{"error":' . (int)$code . '}');
}

$key = trim((string)@file_get_contents(TEXTURE_LOGIN_KEY_FILE));
$time = isset($_SERVER['HTTP_X_TEXTURE_TIME']) ? (string)$_SERVER['HTTP_X_TEXTURE_TIME'] : '';
$ip = isset($_SERVER['HTTP_X_TEXTURE_IP']) ? (string)$_SERVER['HTTP_X_TEXTURE_IP'] : '';
$ua = isset($_SERVER['HTTP_X_TEXTURE_UA']) ? (string)$_SERVER['HTTP_X_TEXTURE_UA'] : '';
$sig = isset($_SERVER['HTTP_X_TEXTURE_SIG']) ? (string)$_SERVER['HTTP_X_TEXTURE_SIG'] : '';
$cookie = isset($_SERVER['HTTP_COOKIE']) ? (string)$_SERVER['HTTP_COOKIE'] : '';

if (strlen($key) < 32 || !ctype_digit($time) || abs(time() - (int)$time) > 30 || filter_var($ip, FILTER_VALIDATE_IP) === false) {
    texture_refuse(400);
}
if (!hash_equals(hash_hmac('sha256', $time . "\n" . $ip . "\n" . $ua . "\n" . $cookie, $key), $sig)) {
    texture_refuse(403);
}

// Act as the visitor, so the forum ties the session to their browser and IP exactly like on its own pages
$_SERVER['HTTP_USER_AGENT'] = $ua;
$_SERVER['HTTP_CF_CONNECTING_IP'] = $ip;
unset($_SERVER['HTTP_X_REAL_IP'], $_SERVER['HTTP_CLIENT_IP'], $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_REFERER']);

error_reporting(E_ALL & ~E_NOTICE);
define('THIS_SCRIPT', 'texture_whoami');
define('CSRF_PROTECTION', true);
define('LOCATION_BYPASS', 1);
define('NOPMPOPUP', 1);
$phrasegroups = array();
$specialtemplates = array();
$globaltemplates = array();
$actiontemplates = array();

require_once('./global.php');

$u = $vbulletin->userinfo;
$out = array('uid' => 0, 'name' => '', 'banned' => false, 'logouthash' => '', 'time' => TIMENOW);
if (!empty($u['userid'])) {
    $charset = !empty($u['lang_charset']) ? $u['lang_charset'] : 'ISO-8859-1';
    $name = unhtmlspecialchars($u['username']);
    if (strtoupper($charset) !== 'UTF-8') {
        $name = iconv($charset, 'UTF-8//IGNORE', $name);
    }
    $out = array(
        'uid'        => (int)$u['userid'],
        'name'       => (string)$name,
        'banned'     => !($u['permissions']['genericoptions'] & $vbulletin->bf_ugp_genericoptions['isnotbannedgroup']),
        'logouthash' => (string)$u['logouthash'],
        'time'       => TIMENOW,
    );
}

$body = json_encode($out);
header('X-Texture-Sig: ' . hash_hmac('sha256', $body, $key));
echo $body;
exit;
