<?php
// Copy to /etc/tbt/config.php on the server (NOT into the repo).
// The app reads DB credentials from /etc/tbt/db.env and the rest from here.
return [
    'site_url'   => 'https://new.toribashtexture.com',
    'mail_from'  => 'admin@toribashtexture.com',
    'mail_name'  => 'Toribash Texture',
    'require_approval' => true,
    'max_upload_bytes' => 20 * 1024 * 1024,
    'max_files_per_pack' => 80,
    'discord' => [
        'mod_queue'   => '',
        'mod_reports' => '',
        'submissions' => '',
    ],
];
