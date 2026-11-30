<?php
declare(strict_types=1);

$u = current_user() ?? redirect('/login?next=' . rawurlencode('/upload'));
page('upload', [
    'title'    => 'Upload a texture',
    'u'        => $u,
    'uploader' => true,
    'limits'   => ['file' => (int)config('max_upload_bytes', 20 * 1024 * 1024)],
]);
