<?php
declare(strict_types=1);

// Bare viewer for the forum's [texturepreview] tag and other iframes.
$p = find_pack($m[1]);
if (!$p) { http_response_code(404); exit('Texture not found'); }
count_view($p['id']);
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self'; script-src 'self' 'wasm-unsafe-eval'; connect-src 'self'; frame-ancestors 'self' https://forum.toribash.com https://forums.toribash.com https://toribash.com https://www.toribash.com https://*.toribash.com");
echo render('embed', ['p' => $p]);
exit;
