<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DB;
use App\Core\Env;

final class SmsBroadcast
{
    /** Optional transport for tests: fn(string $phone, string $message, string $provider): array. */
    public static $sender = null;

    public static function tablesAvailable(): bool
    {
        try {
            DB::q('SELECT 1 FROM sms_broadcasts WHERE 1 = 0');
            DB::q('SELECT 1 FROM sms_broadcast_recipients WHERE 1 = 0');
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function process(): void
    {
        try {
            if (!self::tablesAvailable()) {
                error_log('SMS broadcast tables are missing; run the database repair.');
                return;
            }
            $batch = Env::get('SMS_BROADCAST_BATCH', '25');
            if (!preg_match('/^[+-]?\d+$/D', trim((string)$batch)) || (int)$batch < 1 || (int)$batch > 100) {
                error_log('SMS_BROADCAST_BATCH must be an integer between 1 and 100.');
                return;
            }
            DB::exec("UPDATE sms_broadcast_recipients SET status = 'unknown', finished_at = ? WHERE status = 'sending' AND started_at < ?", [DB::now(), gmdate('Y-m-d H:i:s', time() - 180)]);
            for ($i = 0; $i < (int)$batch; $i++) {
                $id = DB::val("SELECT id FROM sms_broadcast_recipients WHERE status = 'pending' ORDER BY id LIMIT 1");
                if ($id === null) return;
                if (!DB::exec("UPDATE sms_broadcast_recipients SET status = 'sending', started_at = ? WHERE id = ? AND status = 'pending'", [DB::now(), $id])) continue;
                $recipient = DB::one('SELECT r.phone, b.message, b.provider FROM sms_broadcast_recipients r JOIN sms_broadcasts b ON b.id = r.broadcast_id WHERE r.id = ?', [$id]);
                if (!$recipient) continue;
                try {
                    $result = self::$sender !== null
                        ? (self::$sender)($recipient['phone'], $recipient['message'], $recipient['provider'])
                        : Sms::sendSmsByProvider($recipient['phone'], $recipient['message'], $recipient['provider']);
                    $status = ($result['status'] ?? '') === 'success' ? 'sent' : 'unknown';
                } catch (\Throwable $e) {
                    $status = 'unknown';
                }
                if ($status === 'unknown') error_log('SMS provider did not confirm broadcast recipient ' . $id . '.');
                DB::exec("UPDATE sms_broadcast_recipients SET status = ?, finished_at = ? WHERE id = ? AND status IN ('sending', 'unknown')", [$status, DB::now(), $id]);
            }
        } catch (\Throwable $e) {
            error_log('Could not process SMS broadcasts: ' . $e->getMessage());
        }
    }
}
