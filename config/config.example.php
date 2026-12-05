<?php
// Copy to /etc/tbt/config.php (or the folder named by TBT_ETC), NOT into the repo.
// Next to it: db.env (DB_HOST, DB_NAME, DB_USER, DB_PASS, optional DB_SOCKET) and app.key (any long random line).
return [
    'site_url'   => 'https://texture.toribash.com',
    // Running in a subfolder: put the folder in site_url (https://host/some/folder). If the server can't rewrite
    // addresses there, set this to true and pages get addresses like /some/folder/index.php/paint.
    'no_rewrite' => false,
    // Preview only: without db.env, show every page with empty lists instead of an error. Ignored once db.env exists.
    'no_database' => false,
    // Email is only used by old-style password accounts; with Toribash accounts nothing is sent.
    'mail_from'  => '',
    'mail_name'  => 'Toribash Texture',
    // Outgoing mail (verification, password reset). host '' = PHP mail() through the server's own MTA.
    'smtp' => [
        'host' => '', 'port' => 587, 'secure' => 'tls',   // tls (STARTTLS), ssl or none
        'user' => '', 'pass' => '',
    ],
    // Where files live. 'private' holds the original textures and must not be reachable by any URL.
    'storage' => [
        'public'  => '/var/www/tbt/storage',
        'private' => '/var/www/tbt/storage',
    ],
    // Toribash accounts instead of our own: the site must be on a toribash.com subdomain so it gets the forum's cookies.
    // The forum's texture_whoami.php (deploy/forum/) answers who they belong to. The shared key goes in toribash.key
    // next to this file, the same line as on the forum. Off while whoami_url is empty or the key is missing.
    'toribash' => [
        'whoami_url'    => '',      // https://forum.toribash.com/texture_whoami.php
        'cookie_prefix' => '',      // '' = the forum's own, read from FORUM_CONFIG (live: tb5)
        'login_url'     => 'https://forum.toribash.com/login.php',
        'logout_url'    => 'https://forum.toribash.com/login.php',
        'register_url'  => 'https://forum.toribash.com/register.php',
        'forum_url'     => 'https://forum.toribash.com',   // linked from Rules and Privacy
        // forum names that take over their old-site account (role, uploads, favorites) at first sign-in
        'claim_old'     => [],      // e.g. ['Snowman']
    ],
    'require_approval' => true,
    'max_upload_bytes' => 20 * 1024 * 1024,
    'max_files_per_pack' => 80,
    'ads' => [
        'enabled' => true,   // false hides every ad slot
        'rotate'  => 8,      // seconds each ad shows when there are several
        // Leave 'items' out for the two example ads (Crypt Swarm, Toribash); [] = empty placeholders.
        // name (last word is highlighted), url, tag, meta (card line), cta, icon, bg (background image),
        // accent (#hex colour), theme ('plain' or 'cs' for the pixel look)
        // 'items' => [
        //     ['name' => 'Toribash', 'url' => 'https://www.toribash.com/', 'tag' => 'Free physics fighting game.', 'cta' => 'Play free', 'icon' => '/assets/img/logo-160.webp'],
        // ],
    ],
    'discord' => [
        'mod_queue'   => '',
        'mod_reports' => '',
        'submissions' => '',
    ],
];
