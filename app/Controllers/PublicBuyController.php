<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\{App,DB,Env,Request,Response,Settings};
use App\Services\{BundleCatalog,Commission,DataMart,Provider,Paystack,Moolre,OrderSettlement,PhoneLookup};

final class PublicBuyController
{
    private function seller(string $name): ?array
    {
        $raw=trim(rawurldecode($name));
        if ($raw === '' || strtolower($raw) === 'pmu') return null;
        if (in_array(strtolower($raw), ['direct-purchase','direct_purchase'], true)) return DB::one("SELECT * FROM users WHERE role = 'admin' ORDER BY id LIMIT 1");
        foreach (array_unique([$raw,str_replace('-',' ',$raw),str_replace(' ','-',$raw),str_replace('_',' ',$raw)]) as $variant) {
            $seller=DB::one('SELECT * FROM users WHERE LOWER(username) = ? LIMIT 1',[strtolower($variant)]);
            if ($seller) return $seller;
        }
        foreach (array_unique([$raw,str_replace('-',' ',$raw),str_replace(' ','-',$raw),str_replace('_',' ',$raw)]) as $variant) {
            $seller=DB::one('SELECT * FROM users WHERE purchase_slug = ? LIMIT 1',[$variant]);
            if ($seller) return $seller;
        }
        return null;
    }
    private function page(string $view, array $data): Response { return view('public/'.$view,$data,'layouts/base'); }
    public function directPurchase(Request $req): Response
    {
        if (!$this->seller('direct-purchase')) return Response::text('Store not available',404);
        $req->params['username']='direct-purchase';
        return $this->buy($req);
    }
    public function initDirectPurchase(Request $req): Response
    {
        if (!$this->seller('direct-purchase')) return Response::json(['error'=>'Seller not found'],404);
        $req->params['username']='direct-purchase';
        return $this->init($req);
    }
    public function buy(Request $req): Response
    {
        $seller=$this->seller((string)$req->param('username'));
        if (!$seller) return App::notFound($req);
        $bundles=BundleCatalog::forUser($seller);
        if (!$seller['link_active']) {
            $response=$this->page('closed',['seller'=>$seller,'reason'=>'inactive','pageTitle'=>'Store Closed']);
            $response->headers += ['Cache-Control'=>'no-cache, no-store, must-revalidate','Pragma'=>'no-cache','Expires'=>'0']; return $response;
        }
        if ($seller['link_open_from'] && $seller['link_open_to']) {
            $now=date('H:i');
            if ($now < $seller['link_open_from'] || $now > $seller['link_open_to']) return $this->page('closed',['seller'=>$seller,'reason'=>'hours','open_from'=>$seller['link_open_from'],'open_to'=>$seller['link_open_to'],'pageTitle'=>'Store Closed']);
        }
        if ($req->method==='POST') {
            $network=strtoupper($req->str('network')); $volume=$req->str('volume'); $recipient=substr($req->str('recipient'),0,20);
            $back='/buy/'.rawurlencode($seller['username']);
            if (BundleCatalog::disabled($network)) return redirect($back,'error',"$network is currently out of stock. Please try again later.");
            if ($error=PhoneLookup::networkMismatch($network,$recipient)) return redirect($back,'error',$error);
            $price=Commission::getPrice((int)$seller['id'],$network,$volume,'customer') ?? Commission::getPrice((int)$seller['id'],$network,$volume,'base');
            $cost=Commission::getCostForUser($seller,$network,$volume);
            if ($price===null || !$cost) return redirect($back,'error','Bundle not available');
            if ($price<$cost) return redirect($back,'error','This bundle is temporarily unavailable. Please contact the seller.');
            $reference='PB'.strtoupper(bin2hex(random_bytes(8)));
            DB::insert('transactions',['user_id'=>$seller['id'],'reference'=>$reference,'network'=>$network,'volume'=>$volume,'recipient'=>$recipient,'amount'=>$price,'cost'=>$cost,'profit'=>round($price-$cost,2),'status'=>'awaiting_payment','payment_method'=>'paystack','price_type'=>'customer','sold_by'=>$seller['id'],'paystack_ref'=>$req->str('paystack_ref',$reference),'provider'=>Provider::forNetwork($network),'skip_provider'=>(int)!preg_match('/^0[0-9]{9}$/',$recipient),'created_at'=>DB::now(),'updated_at'=>DB::now()]);
            return redirect('/order/success?ref='.rawurlencode($reference));
        }
        $disabled=[]; foreach (['MTN','AT','TEL'] as $network) $disabled[$network]=BundleCatalog::disabled($network);
        $response=$this->page('buy',['seller'=>$seller,'bundles'=>$bundles,'disabled_networks'=>$disabled,'paystack_key'=>Env::get('PAYSTACK_PUBLIC_KEY',''),'payment_provider'=>Settings::get('payment_provider','paystack'),'pageTitle'=>'Buy Data']);
        $response->headers += ['Cache-Control'=>'no-cache, no-store, must-revalidate','Pragma'=>'no-cache','Expires'=>'0']; return $response;
    }
    public function init(Request $req): Response
    {
        $seller=$this->seller((string)$req->param('username'));
        if (!$seller) return Response::json(['error'=>'Seller not found'],404);
        $network=strtoupper($req->str('network')); $volume=$req->str('volume'); $recipient=substr($req->str('recipient'),0,20);
        if (!$network || !$volume || !$recipient) return Response::json(['error'=>'Missing fields'],400);
        if (BundleCatalog::disabled($network)) return Response::json(['error'=>"$network is currently out of stock"],400);
        if ($error=PhoneLookup::networkMismatch($network,$recipient)) return Response::json(['error'=>$error],400);
        $price=Commission::getPrice((int)$seller['id'],$network,$volume,'customer'); $cost=Commission::getCostForUser($seller,$network,$volume);
        if ($price===null || !$cost || $price<$cost) return Response::json(['error'=>'Bundle not available'],400);
        $reference='PB'.strtoupper(bin2hex(random_bytes(8))); $payment=Settings::get('payment_provider','paystack');
        DB::insert('transactions',['user_id'=>$seller['id'],'reference'=>$reference,'network'=>$network,'volume'=>$volume,'recipient'=>$recipient,'amount'=>$price,'cost'=>$cost,'profit'=>round($price-$cost,2),'status'=>'awaiting_payment','payment_method'=>$payment,'price_type'=>'customer','sold_by'=>$seller['id'],'paystack_ref'=>$payment==='paystack' ? $reference : null,'provider'=>Provider::forNetwork($network),'skip_provider'=>(int)!preg_match('/^0[0-9]{9}$/',$recipient),'created_at'=>DB::now(),'updated_at'=>DB::now()]);
        return Response::json(['reference'=>$reference,'amount'=>$payment==='paystack' ? Commission::addPaystackFee($price) : $price]);
    }
    public function success(Request $req): Response
    {
        $reference=$req->str('ref');
        if (!$reference) return redirect('/login');
        $tx=DB::one('SELECT * FROM transactions WHERE reference = ?',[$reference]);
        if (!$tx) return App::notFound($req);
        $seller=DB::one('SELECT * FROM users WHERE id = ?',[$tx['user_id']]);
        return $this->page('success',['tx'=>$tx,'seller'=>$seller,'pageTitle'=>'Order Successful']);
    }
    private function pendingTransaction(Request $req): ?array
    {
        $seller=$this->seller((string)$req->param('username'));
        if (!$seller) return null;
        return DB::one("SELECT * FROM transactions WHERE reference = ? AND user_id = ? AND sold_by = ? AND status = 'awaiting_payment' AND (price_type IS NULL OR price_type != 'pmu')",[$req->str('reference'),$seller['id'],$seller['id']]);
    }
    private function callback(Request $req,string $reference): string
    {
        $base=rtrim((string)Env::get('APP_URL',''),'/');
        if (!$base) {
            $host=(string)($req->server['HTTP_HOST'] ?? 'localhost');
            if (!preg_match('/^[A-Za-z0-9.:-]+$/',$host)) $host='localhost';
            $base=((!empty($req->server['HTTPS']) && $req->server['HTTPS']!=='off') ? 'https://' : 'http://').$host;
        }
        return $base.'/order/success?ref='.rawurlencode($reference);
    }
    private function recordMomoReminder(array $tx, string $payer): void
    {
        try {
            if (class_exists(\App\Services\MomoReminders::class)) \App\Services\MomoReminders::record('transaction',(int)$tx['id'],$payer);
        } catch (\Throwable) {}
    }
    public function chargeMomo(Request $req): Response
    {
        if (!$this->seller((string)$req->param('username'))) return Response::json(['error'=>'Seller not found'],404);
        if (!$req->str('reference')) return Response::json(['error'=>'Missing reference'],400);
        $tx=$this->pendingTransaction($req);
        if (!$tx) return Response::json(['error'=>'Transaction not found'],404);
        $payer=Paystack::normalizeLocalPhone($req->str('payer') ?: $req->str('phone') ?: $tx['recipient']);
        if (strlen($payer)!==10 || $payer[0]!=='0') return Response::json(['error'=>'Enter a valid 10-digit MoMo number to pay from'],400);
        $provider=Paystack::detectMomoProvider($payer);
        if (!$provider) return Response::json(['error'=>'Could not detect the MoMo network for that number'],400);
        $result=Paystack::chargeMobileMoney('customer-'.preg_replace('/\D/','',$payer).'@bestdataofferzone.shop',(int)round(Commission::addPaystackFee((float)$tx['amount'])*100),$tx['paystack_ref'] ?: $tx['reference'],$payer,$provider);
        $gateway=strtolower((string)($result['data']['status'] ?? ''));
        if (($result['status'] ?? false)===true || in_array($gateway,['pending','pay_offline','send_otp','open_url','success'],true)) {
            if ($gateway==='success') OrderSettlement::settlePublicPaystack($tx['paystack_ref'] ?: $tx['reference']);
            elseif (in_array($gateway,['','pending','pay_offline','send_otp','open_url'],true)) $this->recordMomoReminder($tx,$payer);
            return Response::json(['status'=>$gateway==='success' ? 'success' : 'pending','reference'=>$tx['reference'],'display_text'=>$result['data']['display_text'] ?? 'Dial the prompt on your phone and enter your MoMo PIN.','gateway_status'=>$gateway ?: 'pending']);
        }
        return Response::json(['error'=>$result['message'] ?? $result['data']['message'] ?? 'Could not send MoMo prompt'],400);
    }
    public function submitOtp(Request $req): Response
    {
        if (!$this->seller((string)$req->param('username'))) return Response::json(['error'=>'Seller not found'],404);
        $reference=$req->str('reference'); $otp=$req->str('otp');
        if (!preg_match('/^[A-Z0-9_-]{8,32}$/i',$reference)) return Response::json(['error'=>'Invalid payment reference'],400);
        if (!preg_match('/^\d{4,10}$/',$otp)) return Response::json(['error'=>'Enter the verification code sent by Paystack'],400);
        $tx=$this->pendingTransaction($req);
        if (!$tx || $tx['payment_method']!=='paystack') return Response::json(['error'=>'Transaction not found'],404);
        $result=Paystack::submitMobileMoneyOtp($tx['paystack_ref'] ?: $tx['reference'],$otp); $details=$result['data'] ?? null;
        if (($result['_http'] ?? 0)!==200 || ($result['status'] ?? false)!==true || !is_array($details)) return Response::json(['error'=>$result['message'] ?? 'Paystack did not accept the code. Check it and try again.'],400);
        $gateway=strtolower((string)($details['status'] ?? ''));
        if (!in_array($gateway,['pending','pay_offline','send_otp','open_url','success'],true)) return Response::json(['error'=>$details['message'] ?? 'Paystack could not continue the payment.'],400);
        return Response::json(['status'=>$gateway==='success' ? 'success' : 'pending','gateway_status'=>$gateway,'display_text'=>$details['display_text'] ?? 'Code accepted. Waiting for payment confirmation.']);
    }
    public function initCard(Request $req): Response
    {
        if (!$this->seller((string)$req->param('username'))) return Response::json(['error'=>'Seller not found'],404);
        $tx=$this->pendingTransaction($req); if (!$tx) return Response::json(['error'=>'Transaction not found'],404);
        $result=Paystack::initializeCard('customer-'.preg_replace('/\D/','',$tx['recipient'] ?: '0').'@bestdataofferzone.shop',(int)round(Commission::addPaystackFee((float)$tx['amount'])*100),$tx['paystack_ref'] ?: $tx['reference'],$this->callback($req,$tx['reference']));
        if (($result['status'] ?? false)===true && !empty($result['data']['access_code'])) return Response::json(['access_code'=>$result['data']['access_code'],'reference'=>$tx['reference']]);
        return Response::json(['error'=>$result['message'] ?? 'Could not start card checkout'],400);
    }
    public function moolre(Request $req): Response
    {
        if (!$this->seller((string)$req->param('username'))) return Response::json(['error'=>'Seller not found'],404);
        $tx=$this->pendingTransaction($req); if (!$tx) return Response::json(['error'=>'Transaction not found'],404);
        $payer=$req->str('payer') ?: $req->str('phone') ?: $tx['recipient'];
        $result=Moolre::createPaymentLink((float)$tx['amount'],$tx['reference'],'customer-'.$tx['recipient'].'@bestdataofferzone.shop',$this->callback($req,$tx['reference']),null,$payer);
        if (($result['status'] ?? 0)===1) {
            $this->recordMomoReminder($tx,$payer);
            return Response::json(['payment_url'=>$result['payment_url'] ?? '']);
        }
        return Response::json(['error'=>$result['message'] ?? 'Failed to create payment']);
    }
    public function checkPayment(Request $req): Response
    {
        $reference=$req->str('reference');
        if (!preg_match('/^[A-Z0-9_-]{8,32}$/i',$reference)) return Response::json(['status'=>'error','message'=>'Invalid reference'],400);
        $tx=DB::one('SELECT * FROM transactions WHERE reference = ? OR paystack_ref = ? LIMIT 1',[$reference,$reference]);
        if (!$tx || $tx['price_type']==='pmu') return Response::json(['status'=>'error','message'=>'Transaction not found'],404);
        if (in_array($tx['status'],['pending','processing','completed'],true)) return Response::json(['status'=>'success','tx_status'=>$tx['status'],'reference'=>$tx['reference'],'message'=>'Payment confirmed']);
        if (in_array($tx['status'],['failed','refunded'],true)) return Response::json(['status'=>'failed','tx_status'=>$tx['status'],'reference'=>$tx['reference'],'message'=>'Payment or order failed']);
        $verified=Paystack::verifyTransaction($tx['paystack_ref'] ?: $tx['reference'],5); $gateway=strtolower((string)($verified['data']['status'] ?? ''));
        if (($verified['status'] ?? false)===true && $gateway==='success') return Response::json(OrderSettlement::settlePublicPaystack($tx['paystack_ref'] ?: $tx['reference'],(float)($verified['data']['amount'] ?? 0)/100));
        if (in_array($gateway,['failed','abandoned'],true)) return Response::json(['status'=>'failed','message'=>$verified['data']['gateway_response'] ?? 'Payment was cancelled']);
        return Response::json(['status'=>'pending','message'=>'Waiting for confirmation...']);
    }
    public function verifyNumber(Request $req): Response
    {
        $phone=$req->str('phoneNumber'); if (!$phone) return Response::json(['error'=>'Phone number is required'],400);
        $result=DataMart::verifyNumber($phone);
        return ($result['status'] ?? '')==='success' ? Response::json($result['data']) : Response::json(['error'=>$result['message'] ?? 'Verification failed'],400);
    }
    public function verifyNumberBulk(Request $req): Response
    {
        $numbers=$req->input('numbers',[]); if (!$numbers || !is_array($numbers)) return Response::json(['error'=>'numbers array is required'],400);
        return Response::json(DataMart::verifyNumberBulk($numbers));
    }
}
