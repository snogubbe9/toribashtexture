<?php
declare(strict_types=1);

// Lets the site run in a subfolder (site_url https://host/some/folder). Inside the app every address stays
// relative to the site root; the folder is taken off the request here and put back on what is sent out.
// At a domain root, or when reached another way than through site_url's folder, TBT_BASE is '' and this does nothing.
define('TBT_BASE', (function (): string {
    $base = rtrim((string)(parse_url((string)config('site_url', ''), PHP_URL_PATH) ?: ''), '/');
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
    if ($base === '' || $uri === '') return '';
    $uri = (string)preg_replace('#^/%7e#i', '/~', $uri);
    if (!preg_match('#^' . preg_quote($base, '#') . '(?=[/?]|$)#', $uri)) return '';
    $rest = substr($uri, strlen($base));
    if (config('no_rewrite', false)) $rest = (string)preg_replace('#^/index\.php(?=[/?]|$)#', '', $rest);
    $_SERVER['REQUEST_URI'] = ($rest === '' || $rest[0] !== '/') ? '/' . $rest : $rest;
    return $base;
})());

/** Without URL rewriting pages live under /index.php/; files keep their own address. */
function page_prefix(string $path): string {
    return config('no_rewrite', false) && !preg_match('#^/(assets|uploads|models)/#', $path) ? '/index.php' : '';
}

/** Puts the folder in front of a site-root address ("/paint"); anything else is returned as it is. */
function base_url(string $path): string {
    return TBT_BASE !== '' && preg_match('#^/(?![/\\\\])#', $path) ? TBT_BASE . page_prefix($path) . $path : $path;
}

if (TBT_BASE !== '') {
    ob_start(function (string $html): string {
        foreach (headers_list() as $h) {
            if (stripos($h, 'content-type:') === 0 && stripos($h, 'text/html') === false) return $html;
        }
        // User text can't match: e() turns every quote in it into &quot;
        $html = (string)preg_replace_callback('#(\s(?:href|src|action|formaction|poster)=")(/(?!/)[^"]*)#', function ($m) {
            return $m[1] . base_url($m[2]);
        }, $html);
        return (string)preg_replace_callback('#\ssrcset="[^"]*"#', function ($m) {
            return preg_replace('#(["\s,])/(?!/)#', '$1' . TBT_BASE . '/', $m[0]);
        }, $html);
    });
}
