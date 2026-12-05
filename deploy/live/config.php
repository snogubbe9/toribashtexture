<?php
// Live settings for texture.toribash.com. Goes in /etc/texture/config.php.
return [
    'site_url' => 'https://texture.toribash.com',
    'toribash' => [
        'whoami_url' => 'https://forum.toribash.com/texture_whoami.php',
    ],
    'mail_from' => '',
    'storage' => [
        'public'  => '/var/www/forum.toribash.com/cache_images/texturesite',
        'private' => '/var/www/forum.toribash.com/cache_images/.texturesite_private',
    ],
    'require_approval' => true,
    'max_upload_bytes' => 20 * 1024 * 1024,
    'max_files_per_pack' => 80,
    'ads' => [
        'enabled' => true,
        'rotate'  => 8,
    ],
    'discord' => [
        'mod_queue'   => '',
        'mod_reports' => '',
        'submissions' => '',
    ],
];
