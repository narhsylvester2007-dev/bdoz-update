<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\{DB, Env, Request, Response};
use App\Services\{MembershipVerificationException, Paystack, PmuCatalog, PmuMembership, PmuSettlement, Provider};

final class PmuController
{
    public function link(Request $req): Response { return Response::redirect('https://primemechatronunit.site/dashboard?bundles=1'); }

    private function schemaReady(): bool
    {
        try {
            if (DB::driver() === 'sqlite') {
                $columns = array_column(DB::all('PRAGMA table_info(pmu_purchases)'), 'name');
                $indexes = DB::all('PRAGMA index_list(pmu_purchases)'); $unique = [];
                foreach ($indexes as $index) if ($index['unique']) {
                    $name = str_replace("'", "''", $index['name']);
                    $cols = array_column(DB::all("PRAGMA index_info('$name')"), 'name');
                    if (count($cols) === 1) $unique[] = $cols[0];
                }
            } else {
                $columns = array_column(DB::all('SELECT COLUMN_NAME AS name FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', ['pmu_purchases']), 'name');
                $indexes = DB::all('SELECT INDEX_NAME, COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND NON_UNIQUE = 0 ORDER BY INDEX_NAME, SEQ_IN_INDEX', ['pmu_purchases']);
                $groups = []; foreach ($indexes as $index) $groups[$index['INDEX_NAME']][] = $index['COLUMN_NAME'];
                $unique = []; foreach ($groups as $cols) if (count($cols) === 1) $unique[] = $cols[0];
            }
            return !array_diff(['transaction_id','member_id','charge_pesewas','payment_state','request_id','method','access_code','gateway_status','refund_reference','created_at'], $columns) && !array_diff(['request_id','transaction_id'], $unique);
        } catch (\Throwable) { return false; }
    }

    private function partner(Request $req, callable $fn): Response
    {
        $key = trim((string)Env::get('PMU_CHECKOUT_PARTNER_KEY', ''));
        if (strlen($key) < 32 || str_starts_with($key, 'REPLACE_WITH')) return Response::json(['error'=>'PMU checkout is not configured.'], 503);
        if (!hash_equals('Bearer ' . $key, $req->header('Authorization') ?? '')) return Response::json(['error'=>'Unauthorized'], 401);
        if (!$this->schemaReady()) return Response::json(['error'=>'PMU checkout database setup is incomplete.'], 503);
        $result = $fn(); $result->headers['Cache-Control'] = 'no-store'; return $result;
    }

    private function member(Request $req): ?string
    {
        $id = $req->post['memberId'] ?? null;
        if (!is_string($id)) return null;
        $id = strtoupper(trim($id)); return preg_match('/\A[A-Z0-9-]{1,24}\z/D', $id) ? $id : null;
    }

    private function purchase(string $where, array $params): ?array
    {
        return DB::one('SELECT p.*, t.reference, t.network, t.volume, t.recipient, t.amount, t.status AS order_status FROM pmu_purchases p JOIN transactions t ON t.id = p.transaction_id WHERE ' . $where . ' LIMIT 1', $params);
    }

    private function serialize(array $p): array
    {
        $total = rtrim(rtrim(number_format((int)$p['charge_pesewas'] / 100, 2, '.', ''), '0'), '.');
        return ['reference'=>$p['reference'],'requestId'=>$p['request_id'],'network'=>$p['network'],'volume'=>$p['volume'],'recipient'=>$p['recipient'],'price'=>number_format((float)$p['amount'],2,'.',''),'total'=>$total,'paymentStatus'=>$p['payment_state'],'orderStatus'=>$p['order_status'],'method'=>$p['method'],'gatewayStatus'=>$p['gateway_status'],'accessCode'=>$p['payment_state'] === 'awaiting_payment' ? $p['access_code'] : null];
    }

    public function catalog(Request $req): Response
    {
        return $this->partner($req, function () use ($req) {
            if (!$this->member($req)) return Response::json(['error'=>'Invalid member ID.'],400);
            $bundles = array_map(static fn($b) => ['network'=>$b['network'],'volume'=>$b['volume'],'price'=>number_format($b['price'],2,'.',''),'fee'=>number_format($b['fee'],2,'.',''),'total'=>number_format($b['charge'],2,'.','')], PmuCatalog::bundles());
            return Response::json(['bundles'=>$bundles]);
        });
    }

    public function orders(Request $req): Response
    {
        return $this->partner($req, function () use ($req) {
            $member = $this->member($req); if (!$member) return Response::json(['error'=>'Invalid member ID.'],400);
            $rows = DB::all('SELECT p.*, t.reference, t.network, t.volume, t.recipient, t.amount, t.status AS order_status FROM pmu_purchases p JOIN transactions t ON t.id = p.transaction_id WHERE p.member_id = ? ORDER BY p.id DESC LIMIT 30', [$member]);
            return Response::json(['orders'=>array_map([$this,'serialize'], $rows)]);
        });
    }

    public function initialize(Request $req): Response
    {
        return $this->partner($req, function () use ($req) {
            $member = $this->member($req); if (!$member) return Response::json(['error'=>'Invalid member ID.'],400);
            $body = $req->post; $requestId = $body['requestId'] ?? null;
            if (!is_string($requestId) || !preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/D', $requestId)) return Response::json(['error'=>'Invalid purchase request.'],400);
            $existing = $this->purchase('p.request_id = ?', [$requestId]);
            if ($existing) return $existing['member_id'] === $member ? Response::json($this->serialize($existing)) : Response::json(['error'=>'Purchase not found.'],404);
            $network=$body['network'] ?? null; $volume=$body['volume'] ?? null; $recipient=$body['recipient'] ?? null; $method=$body['method'] ?? null; $payer=$body['payer'] ?? '';
            if (!is_string($network) || !is_string($volume) || !is_string($recipient) || !is_string($method) || !is_string($payer) || !in_array($method,['card','mobile_money'],true) || !preg_match('/\A0[0-9]{9}\z/D',$recipient)) return Response::json(['error'=>'Check the network and recipient number.'],400);
            $prefix = substr($recipient,0,3); $networks = ['MTN'=>['054','055','059','024','025','053'], 'AT'=>['027','057','026','056'], 'TEL'=>['020','050','030']];
            foreach ($networks as $net => $prefixes) if (in_array($prefix,$prefixes,true) && $net !== $network) return Response::json(['error'=>'Check the network and recipient number.'],400);
            if ($method === 'mobile_money' && (!preg_match('/\A0[0-9]{9}\z/D',$payer) || !Paystack::detectMomoProvider($payer))) return Response::json(['error'=>'Enter a valid Ghana mobile money number.'],400);
            if (trim((string)Env::get('PAYSTACK_SECRET_KEY','')) === '') return Response::json(['error'=>'BDOZ payment service is not configured.'],503);
            try { $eligible = PmuMembership::verify($member); } catch (MembershipVerificationException) { return Response::json(['error'=>'Membership verification is temporarily unavailable.'],503); }
            if (!$eligible) return Response::json(['error'=>'This membership is not eligible for bundle purchases.'],403);
            $bundle=PmuCatalog::bundle($network,$volume); $admin=DB::val("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1");
            if (!$bundle || !$admin) return Response::json(['error'=>'This bundle is no longer available.'],400);
            if (!is_string($body['expectedTotal'] ?? null) || $body['expectedTotal'] !== number_format($bundle['charge'],2,'.','')) return Response::json(['error'=>'The price changed. Refresh bundles before paying.'],409);
            $reference='PMUB_' . strtoupper(bin2hex(random_bytes(12))); $amount=(int)round($bundle['charge']*100);
            try {
                DB::transaction(static function () use ($admin,$reference,$network,$volume,$recipient,$bundle,$member,$amount,$requestId,$method) {
                    $now=DB::now();
                    $tx=DB::insert('transactions',['user_id'=>$admin,'reference'=>$reference,'paystack_ref'=>$reference,'network'=>$network,'volume'=>$volume,'recipient'=>$recipient,'amount'=>$bundle['price'],'cost'=>$bundle['cost'],'profit'=>round($bundle['price']-$bundle['cost'],2),'status'=>'awaiting_payment','payment_method'=>'paystack','price_type'=>'pmu','provider'=>Provider::forNetwork($network),'skip_provider'=>0,'created_at'=>$now,'updated_at'=>$now]);
                    DB::insert('pmu_purchases',['transaction_id'=>$tx,'member_id'=>$member,'charge_pesewas'=>$amount,'request_id'=>$requestId,'method'=>$method,'gateway_status'=>'initializing','created_at'=>$now]);
                });
            } catch (\PDOException $e) {
                $existing=$this->purchase('p.request_id = ? AND p.member_id = ?',[$requestId,$member]);
                if ($existing) return Response::json($this->serialize($existing));
                if (in_array((string)$e->getCode(),['23000','23505','19'],true)) return Response::json(['error'=>'Purchase request conflicts with another order.'],409);
                throw $e;
            }
            $email='customer-'.$recipient.'@bestdataofferzone.shop';
            $result=$method === 'card' ? Paystack::initializeCard($email,$amount,$reference) : Paystack::chargeMobileMoney($email,$amount,$reference,$payer,Paystack::detectMomoProvider($payer));
            $inner=$result['data'] ?? null; $gateway='unknown'; $code=null;
            if (($result['status'] ?? null) === true && is_array($inner)) {
                if ($method === 'card') { $c=$inner['access_code'] ?? null; if (is_string($c) && strlen($c)>0 && strlen($c)<=255) { $code=$c; $gateway='ready'; } }
                else { $s=$inner['status'] ?? null; if (in_array($s,['pending','pay_offline','send_otp','success'],true)) $gateway=$s; }
            }
            DB::update('pmu_purchases',['gateway_status'=>$gateway,'access_code'=>$code], 'request_id = ?',[$requestId]);
            return Response::json($this->serialize($this->purchase('p.request_id = ?',[$requestId])));
        });
    }

    public function status(Request $req): Response
    {
        return $this->partner($req, function () use ($req) {
            $member=$this->member($req); if (!$member) return Response::json(['error'=>'Invalid member ID.'],400);
            $ref=$req->post['reference'] ?? null; if (!is_string($ref) || !preg_match('/\APMUB_[A-F0-9]{24}\z/D',$ref)) return Response::json(['error'=>'Invalid reference.'],400);
            $p=$this->purchase('p.member_id = ? AND t.reference = ?',[$member,$ref]); if (!$p) return Response::json(['error'=>'Purchase not found.'],404);
            if ($p['payment_state'] === 'awaiting_payment') {
                $result=Paystack::verifyTransaction($ref,10); $data=$result['data'] ?? null;
                if (($result['status'] ?? null) === true && is_array($data)) {
                    if (($data['status'] ?? '') === 'success') {
                        if (($data['reference'] ?? null) !== $ref) return Response::json(['error'=>'Payment reference requires support review.'],502);
                        $settled=PmuSettlement::settle($ref,$data['amount'] ?? null,$data['currency'] ?? null);
                        if ($settled['status'] === 'error') return Response::json(['error'=>$settled['message']],502);
                    } elseif (in_array($data['status'] ?? null,['failed','abandoned'],true)) DB::update('pmu_purchases',['gateway_status'=>$data['status']],'id = ?',[$p['id']]);
                }
                $p=$this->purchase('p.id = ?',[$p['id']]);
            }
            return Response::json($this->serialize($p));
        });
    }

    public function otp(Request $req): Response
    {
        return $this->partner($req, function () use ($req) {
            $member=$this->member($req); if (!$member) return Response::json(['error'=>'Invalid member ID.'],400);
            $ref=$req->post['reference'] ?? null; $otp=$req->post['otp'] ?? null;
            if (!is_string($ref) || !preg_match('/\APMUB_[A-F0-9]{24}\z/D',$ref) || !is_string($otp) || !preg_match('/\A[0-9]{4,10}\z/D',$otp)) return Response::json(['error'=>'Invalid payment reference or code.'],400);
            $p=$this->purchase('p.member_id = ? AND t.reference = ?',[$member,$ref]);
            if (!$p || $p['method'] !== 'mobile_money' || $p['payment_state'] !== 'awaiting_payment') return Response::json(['error'=>'Payment not found.'],404);
            $result=Paystack::submitMobileMoneyOtp($ref,$otp); $data=$result['data'] ?? null;
            if (($result['_http'] ?? 0) === 0) return Response::json(['error'=>'Code submission could not be confirmed. Check payment status.'],502);
            if (($result['_http'] ?? 0) !== 200 || ($result['status'] ?? null) !== true || !is_array($data)) return Response::json(['error'=>'Paystack did not accept the code. Check payment status.'],400);
            $state=$data['status'] ?? null; DB::update('pmu_purchases',['gateway_status'=>in_array($state,['pending','pay_offline','send_otp','success'],true) ? $state : 'unknown'],'id = ?',[$p['id']]);
            return Response::json($this->serialize($this->purchase('p.id = ?',[$p['id']])));
        });
    }
}
