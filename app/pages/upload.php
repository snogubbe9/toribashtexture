<?php
declare(strict_types=1);

$u = current_user();
if (!$u) redirect('/login?next=' . rawurlencode(($_GET['from'] ?? '') === 'paint' ? '/upload?from=paint' : '/upload'));
page('upload', [
    'title'    => 'Upload a texture',
    'u'        => $u,
    'uploader' => true,
    'open'     => setting('uploads_open') === '1' || is_staff($u),
    'limits'   => ['file' => (int)config('max_upload_bytes', 20 * 1024 * 1024)],
]);
