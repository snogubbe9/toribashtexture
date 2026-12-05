<?php
declare(strict_types=1);

// The site runs on PHP 7.4 – 8.4. Stand-ins for what older or leaner servers lack; native functions always win.

if (!function_exists('str_starts_with')) { function str_starts_with(string $h, string $n): bool { return strncmp($h, $n, strlen($n)) === 0; } }
if (!function_exists('str_contains'))    { function str_contains(string $h, string $n): bool { return $n === '' || strpos($h, $n) !== false; } }
if (!function_exists('str_ends_with'))   { function str_ends_with(string $h, string $n): bool { return $n === '' || (strlen($h) >= strlen($n) && substr_compare($h, $n, -strlen($n)) === 0); } }

// mbstring (UTF-8 only, just the functions we use)
if (!function_exists('mb_strlen')) {
    /** Characters of a UTF-8 string; invalid input is split into bytes. */
    function tbt_chars(string $s): array {
        $a = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY);
        return $a === false ? ($s === '' ? [] : str_split($s)) : $a;
    }
    function tbt_chr(int $c): string {
        return $c < 0x80 ? chr($c) : ($c < 0x800 ? chr(0xC0 | $c >> 6) . chr(0x80 | $c & 63) : chr(0xE0 | $c >> 12) . chr(0x80 | $c >> 6 & 63) . chr(0x80 | $c & 63));
    }
    /** upper => lower for Latin, Greek and Cyrillic */
    function tbt_case_map(): array {
        static $m = null;
        if ($m !== null) return $m;
        $m = [];
        foreach ([[0x41, 0x5A, 32], [0xC0, 0xDE, 32], [0x391, 0x3A9, 32], [0x410, 0x42F, 32], [0x400, 0x40F, 80]] as [$a, $b, $d]) {
            for ($c = $a; $c <= $b; $c++) if ($c !== 0xD7 && $c !== 0x3A2) $m[tbt_chr($c)] = tbt_chr($c + $d);
        }
        foreach ([[0x100, 0x130], [0x132, 0x138], [0x139, 0x148], [0x14A, 0x178], [0x179, 0x17F], [0x460, 0x482], [0x48A, 0x4C0]] as [$a, $b]) {
            for ($c = $a; $c < $b; $c += 2) $m[tbt_chr($c)] = tbt_chr($c + 1);
        }
        $m[tbt_chr(0x178)] = tbt_chr(0xFF);
        return $m;
    }
    function mb_strlen($s, $enc = null): int { return count(tbt_chars((string)$s)); }
    function mb_substr($s, $start, $len = null, $enc = null): string { return implode('', array_slice(tbt_chars((string)$s), (int)$start, $len === null ? null : (int)$len)); }
    function mb_strtolower($s, $enc = null): string { return strtr((string)$s, tbt_case_map()); }
    function mb_strtoupper($s, $enc = null): string { return strtr((string)$s, array_flip(tbt_case_map())); }
    function mb_strimwidth($s, $start, $width, $trim = '', $enc = null): string {
        $c = array_slice(tbt_chars((string)$s), (int)$start);
        if (count($c) <= $width) return implode('', $c);
        return implode('', array_slice($c, 0, max(0, (int)$width - mb_strlen($trim)))) . $trim;
    }
}
