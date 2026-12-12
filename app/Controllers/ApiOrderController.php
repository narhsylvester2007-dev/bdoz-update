<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{DB, Request, Response};
use App\Services\{Commission, OrderStatus, PhoneLookup, Provider};

final class ApiOrderController
{
    public function buy(Request $request): Response
    {
        return $this->place($request, false);
    }

    public function order(Request $request): Response
    {
        return $this->place($request, true);
    }

    public function status(Request $request): Response
    {
        $reference = $request->str('ref');
        if ($reference === '') return Response::json(['status' => 'error', 'message' => 'Missing ref'], 400);
        $tx = $this->find($request, $reference);
        if (!$tx) return Response::json(['status' => 'error', 'message' => 'Order not found'], 404);
        $tx = $this->refresh($tx);
        return Response::json(['status' => $tx['status'], 'reference' => $tx['reference']]);
    }

    public function orderStatus(Request $request): Response
    {
        $tx = $this->find($request, (string) $request->param('id'));
        if (!$tx) return Response::json(['status' => 0, 'message' => 'Order not found'], 404);
        $tx = $this->refresh($tx);
        return Response::json([
            'status' => 1, 'order_status' => $tx['status'], 'reference' => $tx['reference'],
            'network' => $tx['network'], 'volume' => $tx['volume'], 'recipient' => $tx['recipient'],
        ]);
    }

    private function find(Request $request, string $reference): ?array
    {
        return DB::one(
            "SELECT * FROM transactions WHERE user_id = ? AND (price_type IS NULL OR price_type != 'pmu') AND (reference = ? OR original_reference = ? OR datawax_order = ?) LIMIT 1",
            [(int) $request->params['_api_user_id'], $reference, $reference, $reference]
        );
    }

    private function refresh(array $tx): array
    {
        $result = Provider::getOrderStatus($tx['datawax_order'] ?: $tx['reference'], $tx['provider'] ?: 'elsbee');
        if (($result['status'] ?? '') === 'success') {
            $raw = $result['data']['status'] ?? '';
            if (is_string($raw) && $raw !== '') {
                OrderStatus::apply((int) $tx['id'], $raw);
                $tx = DB::one('SELECT * FROM transactions WHERE id = ?', [$tx['id']]);
            }
        }
        return $tx;
    }

    private function place(Request $request, bool $alias): Response
    {
        $network = strtoupper($request->str($alias ? 'operator' : 'network'));
        $volume = $request->str($alias ? 'bundleCode' : 'volume');
        $recipient = $request->str($alias ? 'msisdn' : 'customer_number');
        $agentCode = $request->str($alias ? 'agentCode' : 'agent_code');
        $userId = (int) $request->params['_api_user_id'];
        $reference = 'API_' . strtoupper(bin2hex(random_bytes(8)));

        $claim = DB::transaction(static function () use ($network, $volume, $recipient, $agentCode, $userId, $reference): array {
            $lock = DB::driver() === 'mysql' ? ' FOR UPDATE' : '';
            $admin = DB::one("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1" . $lock);
            if (!$admin) return ['status' => 503, 'message' => 'Service unavailable'];
            $since = gmdate('Y-m-d H:i:s', time() - 60);
            DB::exec('DELETE FROM api_order_hits WHERE created_at < ?', [$since]);
            if ((int) DB::val('SELECT COUNT(*) FROM api_order_hits WHERE user_id = ? AND created_at >= ?', [$userId, $since]) >= 60) {
                return ['status' => 429, 'message' => 'Rate limit exceeded. Max 60 requests per minute.'];
            }
            DB::insert('api_order_hits', ['user_id' => $userId, 'created_at' => DB::now()]);

            if ($network === '' || $volume === '' || $recipient === '') return ['status' => 400, 'message' => 'Missing required fields'];
            if (!preg_match('/^0[0-9]{9}$/D', $recipient)) {
                return ['status' => 400, 'message' => 'Invalid phone number format. Use format like 0241899321 (10 digits, starting with 0)'];
            }
            $mismatch = PhoneLookup::networkMismatch($network, $recipient);
            if ($mismatch !== null) return ['status' => 400, 'message' => $mismatch];
            $duplicate = Provider::duplicateOrder($recipient, $network, null, true);
            if ($duplicate) return ['status' => 400, 'message' => 'Active order exists today.'];

            $amount = Commission::getPrice((int) $admin['id'], $network, $volume, 'api');
            if ($amount === null || $amount <= 0) return ['status' => 400, 'message' => 'Package not available'];
            $soldBy = null;
            if ($agentCode !== '' && $agentCode !== '1' && preg_match('/^[0-9]{4}$/D', $agentCode)) {
                $soldBy = DB::val("SELECT id FROM users WHERE ussd_code = ? AND role IN ('agent','admin','subagent') AND is_active = 1 AND is_approved = 1 LIMIT 1", [$agentCode]);
            }
            $provider = Provider::forNetwork($network);
            if (!DB::exec('UPDATE wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ? AND balance >= ?', [$amount, DB::now(), $userId, $amount])) {
                return ['status' => 402, 'message' => 'Insufficient balance'];
            }
            DB::insert('transactions', [
                'user_id' => $userId, 'reference' => $reference, 'network' => $network,
                'volume' => $volume, 'recipient' => $recipient, 'amount' => $amount,
                'status' => 'on_hold', 'payment_method' => 'api', 'sold_by' => $soldBy,
                'provider' => $provider, 'datawax_order' => $reference,
                'created_at' => DB::now(), 'updated_at' => DB::now(),
            ]);
            return ['status' => 200, 'amount' => $amount];
        });
        if ($claim['status'] !== 200) return Response::json(['status' => 0, 'message' => $claim['message']], $claim['status']);

        try {
            $result = Provider::placeOrder($network, $volume, $recipient, $reference);
        } catch (\Throwable $e) {
            error_log('API provider submission failed for ' . $reference . ': ' . $e->getMessage());
            $result = ['status' => 0, 'outcome_unknown' => true];
        }
        if (($result['status'] ?? null) === 1 && !empty($result['order_id'])) {
            DB::transaction(static function () use ($reference, $result, $userId): void {
                $changed = DB::exec("UPDATE transactions SET status = 'pending', datawax_order = ?, provider = ?, updated_at = ? WHERE reference = ? AND status = 'on_hold'", [(string) $result['order_id'], $result['provider'] ?? 'elsbee', DB::now(), $reference]);
                if ($changed) {
                    $user = DB::one('SELECT * FROM users WHERE id = ?' . (DB::driver() === 'mysql' ? ' FOR UPDATE' : ''), [$userId]);
                    if ($user) Commission::maybePayReferralBonus($user);
                }
            });
            return Response::json(['status' => 1, 'message' => 'Order placed', 'reference' => $reference, 'order_id' => (string) $result['order_id']]);
        }
        if (($result['outcome_unknown'] ?? true) === false) {
            $refunded = DB::transaction(static function () use ($reference, $claim, $userId): bool {
                $changed = DB::exec("UPDATE transactions SET status = 'failed', wallet_refunded = 1, updated_at = ? WHERE reference = ? AND status = 'on_hold' AND wallet_refunded = 0", [DB::now(), $reference]);
                if ($changed && !DB::exec('UPDATE wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?', [$claim['amount'], DB::now(), $userId])) {
                    throw new \RuntimeException('Could not refund API order ' . $reference . ': wallet not found.');
                }
                return (bool) $changed;
            });
            if ($refunded) return Response::json(['status' => 0, 'message' => $result['message'] ?? 'Order failed'], 400);
        }
        return Response::json(['status' => 1, 'message' => 'Provider confirmation pending; do not retry.', 'reference' => $reference], 202);
    }
}
