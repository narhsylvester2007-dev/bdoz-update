<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DB;

final class StorefrontOrderEmail
{
    /** @var null|callable(string,string,string):array */
    public static $transport = null;

    public static function sendPending(int $limit = 5): void
    {
        for ($i = 0; $i < $limit; $i++) {
            $sent = DB::transaction(static function (): bool {
                $lock = DB::driver() === 'mysql' ? ' FOR UPDATE' : '';
                $row = DB::one("SELECT q.*, e.status AS event_status, o.reference, o.network, o.volume FROM storefront_order_emails q JOIN delivery_status_events e ON e.id = q.event_id JOIN storefront_orders o ON o.id = e.storefront_order_id WHERE q.status = 'pending' AND q.next_attempt_at <= ? ORDER BY q.id LIMIT 1" . $lock, [DB::now()]);
                if (!$row) return false;
                $status = ucwords(str_replace('_', ' ', $row['event_status']));
                $escape = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $body = '<p>A storefront order status has changed.</p><p>Reference: ' . $escape($row['reference']) . '<br>Bundle: ' . $escape($row['network']) . ' ' . $escape($row['volume']) . '<br>Status: ' . $escape($status) . '</p><p>Sign in to your storefront to view the order timeline.</p>';
                try {
                    [$ok, $message] = self::$transport ? (self::$transport)($row['recipient'], 'Storefront order ' . $status, $body) : Mailer::send($row['recipient'], 'Storefront order ' . $status, $body);
                } catch (\Throwable $e) {
                    $ok = false;
                    $message = $e->getMessage();
                }
                $data = ['attempts' => (int) $row['attempts'] + 1];
                if ($ok) $data += ['status' => 'sent', 'sent_at' => DB::now(), 'last_error' => null];
                else $data += ['last_error' => mb_substr((string) $message, 0, 500), 'next_attempt_at' => gmdate('Y-m-d H:i:s', time() + 900)];
                DB::update('storefront_order_emails', $data, 'id = ?', [$row['id']]);
                return true;
            });
            if (!$sent) return;
        }
    }
}
