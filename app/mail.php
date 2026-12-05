<?php
declare(strict_types=1);

/** Send one transactional email: a short text plus a single button. SMTP when smtp.host is set, else PHP mail(). */
function send_mail(string $to, string $subject, string $text, string $button, string $link): bool {
    require_once __DIR__ . '/lib/PHPMailer/Exception.php';
    require_once __DIR__ . '/lib/PHPMailer/PHPMailer.php';
    require_once __DIR__ . '/lib/PHPMailer/SMTP.php';
    $m = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        if ($host = config('smtp.host')) {
            $m->isSMTP();
            $m->Host = $host;
            $m->Port = (int)config('smtp.port', 587);
            $m->Timeout = 15;
            $m->SMTPAuth = (string)config('smtp.user', '') !== '';
            $m->Username = (string)config('smtp.user', '');
            $m->Password = (string)config('smtp.pass', '');
            $secure = strtolower((string)config('smtp.secure', 'tls'));
            $m->SMTPSecure = $secure === 'none' ? '' : $secure;   // tls = STARTTLS, ssl = implicit TLS
            $m->SMTPAutoTLS = $secure !== 'none';
        } else {
            $m->isMail();
        }
        $from = (string)config('mail_from');
        $m->CharSet = 'UTF-8';
        $m->setFrom($from, (string)config('mail_name', 'Toribash Texture'));
        $m->Sender = $from;
        $m->addAddress($to);
        $m->Subject = $subject;
        $m->isHTML(true);
        $m->Body = '<div style="font:16px/1.5 Arial,sans-serif;max-width:520px">'
            . '<p>' . str_replace("\n\n", '</p><p>', e($text)) . '</p>'
            . '<p><a href="' . e($link) . '" style="display:inline-block;background:#d71e28;color:#fff;padding:12px 22px;text-decoration:none;font-weight:bold">' . e($button) . '</a></p>'
            . '<p style="color:#666;font-size:13px">Or open this link:<br>' . e($link) . '</p></div>';
        $m->AltBody = $text . "\n\n" . $link . "\n";
        $m->send();
        return true;
    } catch (Throwable $e) {
        error_log('[tbt] mail failed: ' . $e->getMessage());
        return false;
    }
}
