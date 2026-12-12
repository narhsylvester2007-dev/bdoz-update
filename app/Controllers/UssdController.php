<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{DB, Request, Response, Settings};
use App\Services\{Commission, Provider, PhoneLookup};

final class UssdController
{
    public function callback(Request $req): Response
    {
        if (Settings::get('maintenance', '0') === '1') {
            return Response::text('END Service is temporarily unavailable. Please try again later.');
        }
        $phone = trim($req->str('phoneNumber'));
        $text = trim($req->str('text'));
        $parts = $text === '' ? [] : array_map('trim', explode('*', $text));
        $level = count($parts);
        if ($level === 0) return $this->continue("Welcome to " . setting('brand_name', 'Best Data Offer Zone') . "\n1. Buy Data\n2. Check Balance\n3. Track Order");
        $choice = $parts[0];
        if ($choice === '1') return $this->buy($parts, $level, $phone);
        if ($choice === '2') return $this->balance($phone);
        if ($choice === '3') return $this->track($parts, $level);
        return $this->end('Invalid selection. Please try again.');
    }

    private function buy(array $parts, int $level, string $phone): Response
    {
        if ($level === 1) return $this->continue("Enter your agent 4-digit code\nor enter 1 to buy from\n" . setting('brand_name', 'Best Data Offer Zone') . " directly:");
        $vendorInput = $parts[1];
        $vendor = $vendorInput === '1'
            ? DB::one("SELECT * FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")
            : (preg_match('/^[0-9]{4}$/D', $vendorInput)
                ? DB::one("SELECT * FROM users WHERE ussd_code = ? AND role IN ('agent','admin','subagent') AND is_active = 1 AND is_approved = 1 LIMIT 1", [$vendorInput])
                : null);
        if (!$vendor) return $this->end('Agent code "' . $vendorInput . '" not found.' . "\nPlease check the code and try again.");
        if ($level === 2) return $this->continue("Vendor: {$vendor['username']}\n\nSelect Network:\n1. MTN\n2. AirtelTigo\n3. Telecel");
        $network = ['1'=>'MTN', '2'=>'AT', '3'=>'TEL'][$parts[2] ?? ''] ?? null;
        if (!$network) return $this->end('Invalid selection. Please try again.');
        $labels = ['MTN'=>'MTN', 'AT'=>'AirtelTigo', 'TEL'=>'Telecel'];
        $bundles = $this->bundles($network, (int) $vendor['id']);
        if ($level === 3) {
            if (!$bundles) return $this->end("No bundles available for {$labels[$network]}. Contact support.");
            $menu = "Select {$labels[$network]} Bundle:\n";
            foreach ($bundles as $i => $bundle) $menu .= ($i + 1) . ". {$bundle['volume']} - GH₵" . number_format((float) $bundle['price'], 2) . "\n";
            return $this->continue(rtrim($menu));
        }
        $choice = (int) ($parts[3] ?? 0);
        if (!isset($bundles[$choice - 1])) return $this->end('Invalid bundle selection. Please try again.');
        $bundle = $bundles[$choice - 1];
        if ($level === 4) return $this->continue("You selected: {$labels[$network]} {$bundle['volume']}\nPrice: GH₵" . number_format((float) $bundle['price'], 2) . "\n\nEnter recipient number:");
        $recipient = $parts[4] ?? '';
        if (strlen($recipient) < 10) return $this->end('Invalid phone number. Please try again.');
        if (PhoneLookup::networkMismatch($network, $recipient) !== null) return $this->end(PhoneLookup::networkMismatch($network, $recipient));
        if ($level === 5) {
            $user = $this->userByPhone($phone);
            if (!$user) return $this->end("Your number is not registered.\nVisit " . setting('brand_name', 'bestdataofferzone.shop') . " to create an account.");
            $wallet = DB::one('SELECT balance FROM wallets WHERE user_id = ?', [$user['id']]);
            $balance = (float) ($wallet['balance'] ?? 0);
            return $this->continue("Confirm Order:\nVendor: {$vendor['username']}\nNetwork: {$labels[$network]}\nBundle: {$bundle['volume']}\nRecipient: $recipient\nCost: GH₵" . number_format((float) $bundle['price'], 2) . "\nWallet: GH₵" . number_format($balance, 2) . "\n\n1. Confirm\n2. Cancel");
        }
        if (($parts[5] ?? '') !== '1') return $this->end('Order cancelled.');
        $user = $this->userByPhone($phone);
        if (!$user) return $this->end('Account not found. Visit bestdataofferzone.shop to register.');
        $cost = Commission::getCostForUser($user, $network, $bundle['volume']);
        if (!$cost) return $this->end('Bundle not available. Please contact support.');
        $created = DB::transaction(function () use ($user, $network, $bundle, $recipient, $cost): ?string {
            $lock = DB::driver() === 'mysql' ? ' FOR UPDATE' : '';
            $wallet = DB::one('SELECT * FROM wallets WHERE user_id = ?' . $lock, [$user['id']]);
            if (!$wallet || (float) $wallet['balance'] < $cost) return null;
            DB::exec('UPDATE wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?', [$cost, DB::now(), $user['id']]);
            $reference = 'USSD_' . strtoupper(bin2hex(random_bytes(6)));
            DB::insert('transactions', [
                'user_id' => $user['id'], 'reference' => $reference, 'network' => $network,
                'volume' => $bundle['volume'], 'recipient' => $recipient, 'amount' => $cost,
                'cost' => $cost, 'profit' => 0, 'status' => 'pending', 'payment_method' => 'wallet',
                'price_type' => 'direct', 'created_at' => DB::now(), 'updated_at' => DB::now(),
            ]);
            return $reference;
        });
        if (!$created) return $this->end("Insufficient top-up balance.\nTop up at bestdataofferzone.shop");
        $tx = DB::one('SELECT id FROM transactions WHERE reference = ?', [$created]);
        $result = Provider::placeOrder($network, $bundle['volume'], $recipient, $created);
        if (($result['status'] ?? 0) === 1) {
            DB::update('transactions', ['datawax_order'=>(string)($result['order_id'] ?? ''), 'provider'=>$result['provider'] ?? 'elsbee', 'updated_at'=>DB::now()], 'id = ?', [$tx['id']]);
            return $this->end("Order placed!\n{$labels[$network]} {$bundle['volume']} -> $recipient\nRef: $created\nData will be delivered shortly.");
        }
        if (($result['outcome_unknown'] ?? true) === false) {
            DB::transaction(function () use ($tx, $user, $cost): void {
                DB::update('transactions', ['status'=>'failed', 'wallet_refunded'=>1, 'updated_at'=>DB::now()], 'id = ?', [$tx['id']]);
                DB::exec('UPDATE wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?', [$cost, DB::now(), $user['id']]);
            });
        } else {
            DB::update('transactions', ['status'=>'on_hold', 'updated_at'=>DB::now()], 'id = ?', [$tx['id']]);
        }
        return $this->end('Order failed: ' . ($result['message'] ?? 'Please try again.'));
    }

    private function bundles(string $network, int $ownerId): array
    {
        $rows = DB::all("SELECT volume, price FROM bundle_prices WHERE owner_id = ? AND network = ? AND price_type = 'customer' AND is_active = 1", [$ownerId, $network]);
        usort($rows, static function (array $a, array $b): int {
            preg_match('/([\d.]+)/', $a['volume'], $ma);
            preg_match('/([\d.]+)/', $b['volume'], $mb);
            return ((float) ($ma[1] ?? 0)) <=> ((float) ($mb[1] ?? 0));
        });
        return array_slice($rows, 0, 8);
    }

    private function userByPhone(string $phone): ?array
    {
        $phone = trim($phone);
        if (str_starts_with($phone, '+233')) $phone = '0' . substr($phone, 4);
        elseif (str_starts_with($phone, '233')) $phone = '0' . substr($phone, 3);
        return DB::one('SELECT * FROM users WHERE phone = ? LIMIT 1', [$phone]);
    }

    private function balance(string $phone): Response
    {
        $user = $this->userByPhone($phone);
        if (!$user) return $this->end("Number not registered.\nVisit bestdataofferzone.shop to create an account.");
        $wallet = DB::one('SELECT balance FROM wallets WHERE user_id = ?', [$user['id']]);
        return $this->end("Hi {$user['username']},\nWallet Balance: GH₵" . number_format((float) ($wallet['balance'] ?? 0), 2) . "\nTop up at bestdataofferzone.shop");
    }

    private function track(array $parts, int $level): Response
    {
        if ($level === 1) return $this->continue("Enter your order reference\n(e.g. USSD_XXXXXX):");
        $ref = strtoupper($parts[1] ?? '');
        $tx = $ref === '' ? null : DB::one('SELECT * FROM transactions WHERE reference = ? LIMIT 1', [$ref]);
        if (!$tx) return $this->end($ref === '' ? 'Invalid reference.' : "Order $ref not found.");
        $labels = ['pending'=>'Processing', 'processing'=>'Processing', 'completed'=>'Delivered', 'failed'=>'Failed'];
        $status = $labels[$tx['status']] ?? ucfirst($tx['status']);
        return $this->end("Order: {$tx['reference']}\n{$tx['network']} {$tx['volume']} -> {$tx['recipient']}\nStatus: $status");
    }

    private function continue(string $text): Response
    {
        return Response::text('CON ' . $text);
    }

    private function end(string $text): Response
    {
        return Response::text('END ' . $text);
    }
}
