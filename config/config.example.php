<?php
// Copy to /etc/tbt/config.php on the server (NOT into the repo).
// DB credentials are read from /etc/tbt/db.env.
return [
    'site_url'   => 'https://new.toribashtexture.com',
    'mail_from'  => 'admin@toribashtexture.com',
    'mail_name'  => 'Toribash Texture',
    'require_approval' => true,
    'max_upload_bytes' => 20 * 1024 * 1024,
    'max_files_per_pack' => 80,
    'ads' => [
        'enabled' => true,          // false hides every ad slot
        'house'   => 'cryptswarm',  // house ads for Crypt Swarm; null = empty placeholders
    ],
    'discord' => [
        'mod_queue'   => '',
        'mod_reports' => '',
        'submissions' => '',
    ],
];
