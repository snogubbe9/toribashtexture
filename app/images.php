<?php
declare(strict_types=1);

// Rebuilding uploaded pictures, so nothing but pixels survives. GD when available, otherwise a strict PNG rebuild in plain PHP.

function has_gd(): bool { return function_exists('imagecreatefrompng') && function_exists('imagepng'); }

/** Re-encode a PNG file. Returns PNG bytes, or null when it isn't a sane PNG within the size limit. */
function clean_png(string $file, int $max): ?string {
    $info = @getimagesize($file);
    if (!$info || $info[2] !== IMAGETYPE_PNG || $info[0] < 1 || $info[1] < 1 || $info[0] > $max || $info[1] > $max) return null;
    if (!has_gd()) return rebuild_png((string)@file_get_contents($file, false, null, 0, 16 * 1024 * 1024));
    $img = @imagecreatefrompng($file);
    if (!$img) return null;
    imagesavealpha($img, true);
    ob_start();
    $ok = imagepng($img, null, 6);
    $out = (string)ob_get_clean();
    return $ok && $out !== '' ? $out : null;
}

/** Square avatar from PNG, JPG or WEBP. Returns [bytes, extension]; throws RuntimeException with a message for the user. */
function make_avatar(string $file): array {
    $info = @getimagesize($file);
    $type = $info ? $info[2] : 0;
    if (!has_gd()) {
        // The page shrinks pictures to a 256 px PNG in the browser; that is also all this server can check safely.
        if ($type !== IMAGETYPE_PNG || $info[0] > 512 || $info[1] > 512) throw new RuntimeException('Use a PNG picture up to 512 × 512 pixels.');
        $png = clean_png($file, 512);
        if ($png === null) throw new RuntimeException('That picture could not be read.');
        return [$png, 'png'];
    }
    $make = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp'][$type] ?? null;
    if (!$info || !$make || !function_exists($make) || $info[0] > 6000 || $info[1] > 6000 || $info[0] * $info[1] > 24000000) throw new RuntimeException('Use a PNG, JPG or WEBP picture (max 6000 pixels).');
    $src = @$make($file);
    if (!$src) throw new RuntimeException('That picture could not be read.');
    $s = min($info[0], $info[1]);
    $dst = imagecreatetruecolor(256, 256);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    imagecopyresampled($dst, $src, 0, 0, intdiv($info[0] - $s, 2), intdiv($info[1] - $s, 2), 256, 256, $s, $s);
    $webp = function_exists('imagewebp');
    ob_start();
    $ok = $webp ? imagewebp($dst, null, 88) : imagepng($dst, null, 6);
    $out = (string)ob_get_clean();
    if (!$ok || $out === '') throw new RuntimeException('The picture could not be saved.');
    return [$out, $webp ? 'webp' : 'png'];
}

/**
 * Strict PNG rebuild without GD: checks every chunk, unpacks and measures the pixel data, and writes a new file with only
 * the header, palette, transparency and freshly compressed pixels. Null for anything unexpected (interlaced, 16-bit, …).
 */
function rebuild_png(string $b): ?string {
    if (!function_exists('gzuncompress') || strncmp($b, "\x89PNG\r\n\x1a\n", 8) !== 0) return null;
    $pos = 8; $len = strlen($b); $keep = ['IHDR' => null, 'PLTE' => null, 'tRNS' => null]; $idat = ''; $done = false; $first = true;
    while ($pos + 12 <= $len) {
        $n = unpack('N', substr($b, $pos, 4))[1];
        $type = substr($b, $pos + 4, 4);
        if ($n > $len - $pos - 12) return null;
        $data = $n ? substr($b, $pos + 8, $n) : '';
        if (unpack('N', substr($b, $pos + 8 + $n, 4))[1] !== (crc32($type . $data) & 0xffffffff)) return null;
        if ($first !== ($type === 'IHDR')) return null;   // IHDR exactly once, first
        $first = false;
        if ($type === 'IDAT') $idat .= $data;
        elseif ($type === 'IEND') { $done = true; break; }
        elseif (array_key_exists($type, $keep)) { if ($keep[$type] !== null) return null; $keep[$type] = $data; }
        elseif ((ord($type[0]) & 32) === 0) return null;   // unknown critical chunk
        $pos += 12 + $n;
    }
    if (!$done || $idat === '' || $keep['IHDR'] === null || strlen($keep['IHDR']) !== 13) return null;
    $h = unpack('Nw/Nh/Cdepth/Ccolor/Ccomp/Cfilter/Cinter', $keep['IHDR']);
    $ch = [0 => 1, 2 => 3, 3 => 1, 4 => 2, 6 => 4][$h['color']] ?? 0;
    if (!$ch || $h['depth'] !== 8 || $h['comp'] || $h['filter'] || $h['inter'] || $h['w'] < 1 || $h['h'] < 1 || $h['w'] > 4096 || $h['h'] > 4096) return null;
    $pal = $keep['PLTE'];
    if ($h['color'] === 3 && ($pal === null || $pal === '' || strlen($pal) % 3 || strlen($pal) > 768)) return null;
    if ($pal !== null && ($h['color'] === 0 || $h['color'] === 4)) return null;
    $trns = $keep['tRNS'];
    if ($trns !== null) {
        $want = [0 => 2, 2 => 6][$h['color']] ?? -1;
        if ($h['color'] === 3 ? strlen($trns) > strlen((string)$pal) / 3 : strlen($trns) !== $want) return null;
    }
    $row = 1 + $h['w'] * $ch; $size = $row * $h['h'];
    $raw = @gzuncompress($idat, $size + 1);
    if ($raw === false || strlen($raw) !== $size) return null;
    for ($y = 0; $y < $h['h']; $y++) if (ord($raw[$y * $row]) > 4) return null;   // filter types 0–4
    $chunk = function (string $t, string $d): string { return pack('N', strlen($d)) . $t . $d . pack('N', crc32($t . $d)); };
    return "\x89PNG\r\n\x1a\n" . $chunk('IHDR', $keep['IHDR']) . ($h['color'] === 3 ? $chunk('PLTE', (string)$pal) : '') . ($trns !== null ? $chunk('tRNS', $trns) : '') . $chunk('IDAT', (string)gzcompress($raw, 6)) . $chunk('IEND', '');
}
