<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\{DB, Env, Request, Response};
use App\Services\{Mailer, OrderStatus, OrderPoller, OrderSettlement, Paystack, Provider};

final class WebhookController
{
    private function verify(Request $req, string $key, string $header, string $error): ?Response
    {
        $secret = (string) Env::get($key, '');
        if ($secret === '') return Response::json(['error'=>'Webhook is not configured'], 503);
        $signature = $req->header($header) ?? '';
        if ($signature === '' || !hash_equals(hash_hmac('sha256', $req->rawBody(), $secret), $signature)) return Response::json(['error'=>$error], 400);
        return null;
    }

    private function log(string $source, string $event, array $payload): void
    {
        DB::insert('webhook_logs', ['source'=>$source, 'event'=>substr($event, 0, 50), 'payload'=>substr((string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 4000), 'status'=>'received', 'created_at'=>DB::now()]);
    }

    private function find(string $external, string $providerRef): ?array
    {
        if ($external !== '') {
            $tx = DB::one("SELECT * FROM transactions WHERE (reference = ? AND (price_type IS NULL OR price_type != 'pmu' OR retry_count = 0)) OR (price_type = 'pmu' AND provider_ref = ?) LIMIT 1", [$external, $external]);
            if ($tx) return $tx;
        }
        if ($providerRef !== '') {
            $tx = DB::one('SELECT * FROM transactions WHERE datawax_order = ? LIMIT 1', [$providerRef]);
            if ($tx) return $tx;
        }
        return $external !== '' ? DB::one('SELECT * FROM transactions WHERE datawax_order = ? LIMIT 1', [$external]) : null;
    }

    private function provider(Request $req, string $provider): Response
    {
        $event = $req->json();
        $name = (string) ($event['event'] ?? '');
        $data = $event['data'] ?? [];
        if (!is_array($data)) $data = [];
        if ($provider === 'elsbee') {
            $data = $event['order'] ?? ($event['data'] ?? $event);
            if (!is_array($data)) $data = [];
            $external = trim((string) ($data['external_reference'] ?? $data['reference'] ?? ''));
            $providerRef = trim((string) ($data['id'] ?? $data['order_id'] ?? ''));
            $raw = trim((string) ($data['status'] ?? ''));
        } elseif ($provider === 'datamart') {
            $external = (string) ($data['ref'] ?? $data['reference'] ?? '');
            $providerRef = (string) ($data['orderReference'] ?? $data['trackId'] ?? $data['id'] ?? '');
            $raw = (string) ($data['status'] ?? '');
            if ($raw === '') $raw = ['order.completed'=>'completed','order.delivered'=>'completed','order.failed'=>'failed','order.refunded'=>'refunded','order.processing'=>'processing','order.created'=>'pending'][strtolower($name)] ?? '';
            $raw = ['pending'=>'pending','waiting'=>'pending','processing'=>'processing','completed'=>'completed','delivered'=>'completed','success'=>'completed','successful'=>'completed','failed'=>'failed','refunded'=>'refunded','cancelled'=>'failed'][strtolower($raw)] ?? '';
        } else {
            $external = (string) ($data['reference'] ?? $data['ref'] ?? $data['orderReference'] ?? '');
            $providerRef = (string) ($data['order_id'] ?? $data['orderId'] ?? $data['trackId'] ?? '');
            $raw = trim((string) ($data['status'] ?? ''));
        }
        $this->log($provider, $name ?: $raw, $event);
        $tx = $this->find($external, $providerRef);
        if (!$tx) return Response::json(['status'=>'ok','note'=>'transaction not found']);
        if ($raw !== '' && !($provider === 'datamart' && $raw === 'failed' && in_array($tx['status'], ['processing','pending'], true))) OrderStatus::apply((int) $tx['id'], $raw, $provider);
        return Response::json(['status'=>'ok']);
    }

    public function elsbee(Request $req): Response
    {
        $event = $req->json();
        $dm = in_array(strtolower((string) ($event['event'] ?? '')), ['order.completed','order.delivered','order.failed','order.refunded','order.processing','order.created'], true);
        if ($req->header('X-DataMart-Signature')) $invalid = $this->verify($req, 'DATAMART_WEBHOOK_SECRET', 'X-DataMart-Signature', 'Invalid DataMart signature');
        else $invalid = $this->verify($req, 'ELSBEE_API_KEY', 'X-Signature', 'Invalid signature');
        return $invalid ?: $this->provider($req, $dm ? 'datamart' : 'elsbee');
    }

    public function datamart(Request $req): Response
    {
        return $this->verify($req, 'DATAMART_WEBHOOK_SECRET', 'X-DataMart-Signature', 'Invalid DataMart signature') ?: $this->provider($req, 'datamart');
    }

    public function browndatahub(Request $req): Response
    {
        return $this->verify($req, 'BROWNDATAHUB_WEBHOOK_SECRET', 'X-BrownDataHub-Signature', 'Invalid BrownDataHub signature') ?: $this->provider($req, 'browndatahub');
    }

    public function paystack(Request $req): Response
    {
        $secret=(string)Env::get('PAYSTACK_SECRET_KEY','');
        if (!$secret) return Response::json(['error'=>'Paystack webhook is not configured'],503);
        if (!Paystack::verifySignature($req->rawBody(),$req->header('X-Paystack-Signature') ?? '')) return Response::json(['error'=>'Invalid signature'],400);
        $event=$req->json(); $type=(string)($event['event'] ?? ''); $this->log('paystack',$type,$event);
        if (!in_array($type,['charge.success','transaction.successful'],true)) return Response::json(['status'=>'ok']);
        $data=$event['data'] ?? []; if (!is_array($data)) return Response::json(['error'=>'Invalid payload'],400);
        $reference=(string)($data['reference'] ?? '');
        if ($reference==='' || strtoupper((string)($data['currency'] ?? ''))!=='GHS') return Response::json(['error'=>'Invalid payment'],400);
        $paid=(float)($data['amount'] ?? 0)/100;
        if (str_starts_with($reference,'TOPUP_') || str_starts_with($reference,'TOPUP-') || DB::val("SELECT 1 FROM transactions WHERE (reference = ? OR paystack_ref = ?) AND network = 'TOPUP'",[$reference,$reference])) {
            if (!class_exists('App\\Services\\TopupSettlement')) return Response::json(['error'=>'Settlement unavailable'],503);
            $result=\App\Services\TopupSettlement::settle($reference,'paystack',$paid);
            return in_array($result['status'] ?? '',['success','ok','completed'],true) ? Response::json(['status'=>'ok']) : Response::json(['error'=>$result['message'] ?? 'Settlement unavailable'],503);
        }
        if (str_starts_with($reference,'PMUB_')) {
            $result=\App\Services\PmuSettlement::settle($reference,$data['amount'] ?? null,$data['currency'] ?? null);
            return ($result['status'] ?? '') === 'paid' ? Response::json(['status'=>'ok']) : Response::json(['error'=>$result['message'] ?? 'Settlement unavailable'],503);
        }
        if (preg_match('/^(SFO|SFP|CHK_)/',$reference)) return Response::json(['error'=>'Settlement unavailable'],503);
        if (str_starts_with($reference,'SMM') || DB::val('SELECT 1 FROM subscription_orders WHERE paystack_ref = ? OR reference = ? LIMIT 1',[$reference,$reference])) {
            if (!class_exists('App\\Services\\Smm')) return Response::json(['error'=>'Settlement unavailable'],503);
            $result=\App\Services\Smm::settle($reference,$paid);
            return ($result['status'] ?? '')==='success' ? Response::json(['status'=>'ok']) : Response::json(['error'=>$result['message'] ?? 'Settlement unavailable'],503);
        }
        $result=OrderSettlement::settlePublicPaystack($reference,$paid);
        return ($result['status'] ?? '')==='error' ? Response::json(['error'=>$result['message'] ?? 'Settlement unavailable'],503) : Response::json(['status'=>'ok']);
    }
    public function moolre(Request $req): Response
    {
        $invalid=$this->verify($req,'MOOLRE_PRIVATE_API_KEY','X-Moolre-Signature','Invalid signature'); if ($invalid) return $invalid;
        $event=$req->json(); $this->log('moolre',(string)($event['event'] ?? ''),$event);
        $transaction=$event['transaction'] ?? [];
        if (($event['status'] ?? null)!==1 || ($transaction['transaction_status'] ?? '')!=='success') return Response::json(['status'=>'ok']);
        $reference=(string)($transaction['reference'] ?? '');
        if (str_starts_with($reference,'TOPUP_') || str_starts_with($reference,'TOPUP-')) {
            if (strtoupper((string)($transaction['currency'] ?? '')) !== 'GHS') return Response::json(['error'=>'Invalid payment currency'],400);
            if (!class_exists('App\\Services\\TopupSettlement')) return Response::json(['error'=>'Settlement unavailable'],503);
            $result=\App\Services\TopupSettlement::settle($reference,'moolre',$transaction['amount'] ?? null);
            return in_array($result['status'] ?? '',['success','ok','completed'],true) ? Response::json(['status'=>'ok']) : Response::json(['error'=>$result['message'] ?? 'Settlement unavailable'],503);
        }
        $tx=DB::one('SELECT * FROM transactions WHERE reference = ?',[$reference]);
        if (!$tx) return Response::json(['error'=>'Transaction not found'],503);
        if ($tx['skip_provider']) { DB::exec("UPDATE transactions SET status = 'failed', provider_ref = ?, updated_at = ? WHERE id = ? AND status = 'awaiting_payment'",[(string)($transaction['transaction_ref'] ?? ''),DB::now(),$tx['id']]); return Response::json(['status'=>'ok','note'=>'skipped provider due to invalid format']); }
        $result=OrderSettlement::settlePublicPaystack($reference,isset($transaction['amount']) ? (float)$transaction['amount'] : null);
        if (($result['status'] ?? '')==='error') return Response::json(['error'=>$result['message'] ?? 'Settlement unavailable'],503);
        DB::update('transactions',['provider_ref'=>(string)($transaction['transaction_ref'] ?? '')],'id = ?',[$tx['id']]);
        return Response::json(['status'=>'ok']);
    }
    public function poll(Request $req): Response
    {
        $allowed=array_filter([(string)Env::get('POLL_SECRET',''),(string)Env::get('ELSBEE_API_KEY','')]);
        if (!$allowed) return Response::json(['error'=>'Polling is not configured'],503);
        $provided=$req->str('secret') ?: trim((string)$req->header('X-Poll-Secret')); $valid=false;
        foreach ($allowed as $secret) if ($provided!=='' && hash_equals(trim($secret),$provided)) $valid=true;
        if (!$valid) return Response::json(['error'=>'Unauthorized'],401);
        $cooldown=(int)Env::get('POLL_COOLDOWN_SECONDS','240'); $last=(int)\App\Core\Settings::get('poll_last_run','0');
        if ($req->str('force')!=='1' && $last && time()-$last<$cooldown) return Response::json(['skipped'=>true,'reason'=>'cooldown','next_in'=>$cooldown-(time()-$last),'checked'=>0,'updated'=>[],'errors'=>[]]);
        \App\Core\Settings::set('poll_last_run',(string)time());
        $result=OrderPoller::run((int)Env::get('POLL_BATCH','8'),(float)Env::get('POLL_PAUSE_SECONDS','0.5'));
        return Response::json(['status'=>'ok','keepalive'=>true]+$result);
    }
    public function debugOrder(Request $req): Response { return $this->debug($req,false); }
    public function debugDatamart(Request $req): Response { return $this->debug($req,true); }
    private function debug(Request $req,bool $datamart): Response
    {
        $secret=(string)Env::get('ELSBEE_API_KEY',''); $provided=$req->str('secret');
        if (!$secret || !$provided || !hash_equals($secret,$provided)) return Response::json(['error'=>'Unauthorized'],401);
        $ref=$req->str('ref'); $query=$datamart ? ($req->str('track') ?: $ref) : $ref;
        if (!$query) return Response::json(['error'=>$datamart ? 'Pass ?ref=<BDOZ_ref> or ?track=<numeric_id>' : 'Pass ?ref=<reference_or_order_id>'],400);
        $tx=$this->find($ref,$query); $provider=$datamart ? 'datamart' : 'elsbee';
        $out=['queried_ref'=>$query,'tx_found'=>(bool)$tx,'tx_status'=>$tx['status'] ?? null,'tx_datawax_order'=>$tx['datawax_order'] ?? null,$provider.'_response'=>Provider::getOrderStatus($query,$provider)];
        if ($datamart) $out['tx_provider']=$tx['provider'] ?? null;
        return Response::json($out);
    }
    public function wigalSms(Request $req): Response
    {
        $this->log('wigal_sms', 'delivery_status', $req->post);
        return Response::json(['status'=>'ok']);
    }

    public function rezolv(Request $req): Response
    {
        $invalid = $this->verify($req, 'REZOLV_WEBHOOK_SECRET', 'X-Rezolv-Signature', 'Invalid signature');
        if ($invalid) return $invalid;
        $event = $req->json(); $type = (string) ($event['event'] ?? ''); $ticket = $event['data'] ?? [];
        if (!is_array($ticket)) $ticket = [];
        $customer = is_array($ticket['customer'] ?? null) ? $ticket['customer'] : [];
        $subject = (string) ($ticket['subject'] ?? 'No subject');
        $adminId = DB::val("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1");
        if ($adminId) DB::insert('audit_logs', ['admin_id'=>$adminId,'action'=>'rezolv_'.substr($type,0,90),'target'=>'ticket:'.(string) ($ticket['id'] ?? ''),'detail'=>substr((string) ($customer['name'] ?? 'Unknown').' ('.(string) ($customer['email'] ?? '').') — '.$subject,0,500),'created_at'=>DB::now()]);
        $email = (string) Env::get('SUPPORT_EMAIL', '');
        if ($email !== '') Mailer::send($email, 'Ticket Event [' . str_replace('.', ' ', $type) . '] ' . $subject, '<p>' . htmlspecialchars((string) ($ticket['message'] ?? $ticket['body'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>');
        return Response::json(['status'=>'ok']);
    }
}
