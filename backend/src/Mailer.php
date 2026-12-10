<?php
declare(strict_types=1);

namespace App;

use PHPMailer\PHPMailer\PHPMailer;

class Mailer
{
    public static function configured(): bool
    {
        return (string)env('MAIL_USERNAME', '') !== '' && (string)env('MAIL_PASSWORD', '') !== '';
    }

    /**
     * Sends an email. Never throws: failures are retried up to 3 times and then logged,
     * so the in-app notification still stands (spec: "Email delivery fails").
     */
    public static function send(string $to, string $name, string $subject, string $text, string $link = ''): bool
    {
        if (!self::configured() || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            self::log($to, $subject, 'skipped (mail not configured)');
            return false;
        }
        if ((string)env('MAIL_ENABLED', '1') === '0') {
            self::log($to, $subject, 'skipped (MAIL_ENABLED=0)');
            return false;
        }
        // Never send real mail to reserved test domains (demo/seed accounts use these).
        if (preg_match('/\.(local|test|example|invalid|localhost)$/i', $to)) {
            self::log($to, $subject, 'skipped (test address)');
            return false;
        }
        $autoload = APP_ROOT . '/vendor/autoload.php';
        if (!is_file($autoload)) {
            self::log($to, $subject, 'skipped (PHPMailer missing)');
            return false;
        }
        require_once $autoload;

        $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $appUrl = rtrim((string)env('APP_URL', 'http://localhost:5173'), '/');
        $body = '<div style="font-family:Segoe UI,Arial,sans-serif;max-width:560px;margin:auto;color:#0f172a">'
            . '<div style="background:#e0f2fe;padding:16px 20px;border-radius:12px 12px 0 0;color:#0369a1;font-weight:700">InternFinder</div>'
            . '<div style="border:1px solid #e0f2fe;border-top:0;padding:20px;border-radius:0 0 12px 12px">'
            . '<p>Hi ' . $h($name ?: 'there') . ',</p><p>' . nl2br($h($text)) . '</p>'
            . ($link ? '<p><a href="' . $h($appUrl . $link) . '" style="background:#0ea5e9;color:#fff;padding:10px 16px;border-radius:8px;text-decoration:none">Open InternFinder</a></p>' : '')
            . '</div></div>';

        $last = '';
        for ($i = 0; $i < 3; $i++) {
            try {
                $m = new PHPMailer(true);
                $m->isSMTP();
                $m->Host = (string)env('MAIL_HOST', 'smtp.gmail.com');
                $m->SMTPAuth = true;
                $m->Username = (string)env('MAIL_USERNAME');
                $m->Password = (string)env('MAIL_PASSWORD');
                $m->SMTPSecure = 'tls';
                $m->Port = (int)env('MAIL_PORT', 587);
                $m->Timeout = 10;
                $m->CharSet = 'UTF-8';
                $m->setFrom((string)env('MAIL_USERNAME'), (string)env('MAIL_FROM_NAME', 'InternFinder'));
                $m->addAddress($to, $name);
                $m->isHTML(true);
                $m->Subject = $subject;
                $m->Body = $body;
                $m->AltBody = $text . ($link ? "\n\n" . $appUrl . $link : '');
                $m->send();
                self::log($to, $subject, 'sent');
                return true;
            } catch (\Throwable $e) {
                $last = $e->getMessage();
            }
        }
        self::log($to, $subject, 'failed: ' . $last);
        return false;
    }

    private static function log(string $to, string $subject, string $status): void
    {
        try {
            Db::insert('email_log', ['to_email' => $to, 'subject' => mb_substr($subject, 0, 200), 'status' => mb_substr($status, 0, 255), 'created_at' => now()]);
        } catch (\Throwable $e) {
            error_log('[mail] ' . $e->getMessage());
        }
    }
}
