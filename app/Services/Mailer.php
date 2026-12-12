<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Env;

final class Mailer
{
    /** @return array{bool,string} */
    public static function send(string|array $to, string $subject, string $html): array
    {
        $to = array_values(array_filter((array) $to, fn($v) => is_string($v) && filter_var($v, FILTER_VALIDATE_EMAIL)));
        if (!$to) return [false, 'No recipient'];
        $transport = strtolower(trim((string) Env::get('MAIL_TRANSPORT', 'https')));
        if (!in_array($transport, ['smtp', 'https'], true)) return [false, 'MAIL_TRANSPORT must be https or smtp.'];
        $name = (string) Env::get('MAIL_SENDER_NAME', 'Best Data Offer Zone');
        $sender = (string) (Env::get('MAIL_DEFAULT_SENDER') ?: Env::get('MAIL_USERNAME') ?: Env::get('BREVO_SENDER') ?: 'noreply@bestdataofferzone.shop');
        if ($transport === 'smtp') return self::smtp($to, $subject, $html, $name, $sender);
        $brevo = trim((string) (Env::get('BREVO_API_KEY') ?: Env::get('MAIL_API_KEY', '')));
        $resend = trim((string) Env::get('RESEND_API_KEY', ''));
        $error = 'No mail API key set. Add BREVO_API_KEY to .env';
        if ($brevo !== '') {
            [$ok, $error] = self::post((string) Env::get('BREVO_API_URL', 'https://api.brevo.com/v3/smtp/email'), ['sender'=>['name'=>$name,'email'=>$sender], 'to'=>array_map(fn($v)=>['email'=>$v], $to), 'subject'=>$subject, 'htmlContent'=>$html], ['api-key: '.$brevo]);
            if ($ok) return [true, 'sent via Brevo'];
        }
        if ($resend !== '') {
            [$ok, $error] = self::post((string) Env::get('RESEND_API_URL', 'https://api.resend.com/emails'), ['from'=>"$name <$sender>", 'to'=>$to, 'subject'=>$subject, 'html'=>$html], ['Authorization: Bearer '.$resend]);
            if ($ok) return [true, 'sent via Resend'];
        }
        return [false, $error];
    }
    private static function post(string $url, array $body, array $headers): array
    {
        $headers[] = 'Content-Type: application/json';
        $headers[] = 'Accept: application/json';
        $ctx = stream_context_create(['http'=>['method'=>'POST','header'=>implode("\r\n", $headers),'content'=>json_encode($body),'timeout'=>20,'ignore_errors'=>true]]);
        try {
            $response = @file_get_contents($url, false, $ctx);
            $status = $http_response_header[0] ?? '';
            if (preg_match('/\s2\d\d\b/', $status)) return [true, 'ok'];
            return [false, trim($status . ': ' . substr((string) $response, 0, 300)) ?: 'Mail delivery failed'];
        } catch (\Throwable $e) { return [false, $e->getMessage()]; }
    }
    private static function smtp(array $to, string $subject, string $html, string $name, string $sender): array
    {
        $server = trim((string) Env::get('MAIL_SERVER', ''));
        $user = trim((string) Env::get('MAIL_USERNAME', ''));
        $password = (string) Env::get('MAIL_PASSWORD', '');
        $port = (int) Env::get('MAIL_PORT', '465');
        if ($server === '' || $user === '' || $password === '') return [false, 'SMTP server, username, and password are required.'];
        if ($port < 1 || $port > 65535) return [false, 'MAIL_PORT must be a valid port number.'];
        if (preg_match('/[\r\n]/', $subject.$name.$sender.implode('', $to))) return [false, 'Invalid mail header'];
        $fp = null;
        try {
            $fp = @stream_socket_client('ssl://'.$server.':'.$port, $errno, $errstr, 20);
            if (!$fp) return [false, 'SMTP connection or authentication failed: '.$errstr];
            stream_set_timeout($fp, 20);
            $read = static function () use ($fp): int {
                $line = '';
                do { $part = fgets($fp, 4096); if ($part === false) throw new \RuntimeException('SMTP connection closed'); $line = $part; } while (isset($part[3]) && $part[3] === '-');
                return (int) substr($line, 0, 3);
            };
            $cmd = static function (string $command, array $codes) use ($fp, $read): void {
                if (fwrite($fp, $command."\r\n") === false || !in_array($read(), $codes, true)) throw new \RuntimeException('SMTP command rejected');
            };
            if ($read() !== 220) throw new \RuntimeException('SMTP greeting rejected');
            $cmd('EHLO localhost', [250]); $cmd('AUTH LOGIN', [334]); $cmd(base64_encode($user), [334]); $cmd(base64_encode($password), [235]);
            $cmd('MAIL FROM:<'.$sender.'>', [250]); foreach ($to as $recipient) $cmd('RCPT TO:<'.$recipient.'>', [250,251]);
            $cmd('DATA', [354]);
            $headers = 'From: '.mb_encode_mimeheader($name).' <'.$sender.">\r\nTo: ".implode(', ', $to)."\r\nSubject: ".mb_encode_mimeheader($subject)."\r\nMIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n";
            $message = preg_replace('/(?m)^\./', '..', str_replace(["\r\n", "\r"], "\n", $html));
            $cmd($headers.str_replace("\n", "\r\n", $message)."\r\n.", [250]);
            return [true, 'sent via SMTP'];
        } catch (\Throwable $e) { return [false, 'SMTP delivery failed: '.$e->getMessage()]; }
        finally { if (is_resource($fp)) fclose($fp); }
    }
}