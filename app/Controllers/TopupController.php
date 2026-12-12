<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\{Auth,DB,Env,Request,Response,Settings};
use App\Services\{Moolre,Paystack,TopupSettlement};

final class TopupController
{
    private function uid(): int { return Auth::isAdmin() ? (int)(DB::val("SELECT id FROM users WHERE role='admin' ORDER BY id LIMIT 1") ?: Auth::id()) : Auth::id(); }
    private function transaction(string $ref): ?array { return DB::one("SELECT * FROM transactions WHERE network='TOPUP' AND user_id=? AND (reference=? OR paystack_ref=?)",[$this->uid(),$ref,$ref]); }
    private function create(string $ref,float $amount,string $provider): void
    {
        DB::insert('transactions',['user_id'=>$this->uid(),'reference'=>$ref,'network'=>'TOPUP','volume'=>'0','recipient'=>substr((string)Auth::user()['email'],0,20),'amount'=>$amount,'cost'=>$amount,'profit'=>0,'status'=>'awaiting_payment','payment_method'=>$provider,'price_type'=>'topup','paystack_ref'=>$provider==='paystack'?$ref:null,'created_at'=>DB::now(),'updated_at'=>DB::now()]);
    }
    private function callback(Request $r,string $path): string
    {
        $base=rtrim((string)Env::get('APP_URL',''),'/');if (!$base) { $host=$r->server['HTTP_HOST'] ?? 'localhost'; $base=(!empty($r->server['HTTPS']) && $r->server['HTTPS']!=='off'?'https':'http').'://'.$host; }return $base.$path;
    }
    public function index(Request $r): Response
    {
        return view('dashboard/topup',['pageTitle'=>'Top Up Wallet','active'=>'topup.topup_page','wallet_balance'=>(float)(DB::val('SELECT balance FROM wallets WHERE user_id=?',[$this->uid()]) ?: 0),'payment_provider'=>Settings::get('payment_provider','paystack'),'paystack_key'=>Env::get('PAYSTACK_PUBLIC_KEY','')],'layouts/dashboard');
    }
    public function init(Request $r): Response
    {
        $raw=$r->post['amount'] ?? '0';if(!is_numeric($raw) || !is_finite((float)$raw)) return Response::json(['error'=>'Invalid amount'],400);$amount=round((float)$raw,2);
        if($amount<1) return Response::json(['error'=>'Minimum top-up amount is GH₵1'],400);
        $ref='TOPUP_'.strtoupper(bin2hex(random_bytes(8)));$this->create($ref,$amount,'paystack');return Response::json(['reference'=>$ref,'amount'=>$amount,'charge_amount'=>TopupSettlement::chargeAmount($amount)]);
    }
    public function charge(Request $r): Response
    {
        $ref=$r->str('reference');if(!$ref) return Response::json(['error'=>'Missing reference'],400);$tx=$this->transaction($ref);
        if(!$tx || $tx['status']!=='awaiting_payment' || $tx['payment_method']!=='paystack') return Response::json(['error'=>'Transaction not found'],404);
        $payer=Paystack::normalizeLocalPhone($r->str('payer',$r->str('phone',(string)(Auth::user()['phone'] ?? ''))));
        if(strlen($payer)!==10 || $payer[0]!=='0') return Response::json(['error'=>'Enter a valid 10-digit MoMo number to pay from'],400);
        $provider=Paystack::detectMomoProvider($payer);if(!$provider) return Response::json(['error'=>'Could not detect the MoMo network for that number'],400);
        $res=Paystack::chargeMobileMoney(Auth::user()['email'],(int)round(TopupSettlement::chargeAmount((float)$tx['amount'])*100),$tx['reference'],$payer,$provider);$data=is_array($res['data'] ?? null)?$res['data']:[];$status=strtolower((string)($data['status'] ?? ''));
        if(($res['status'] ?? false)===true || in_array($status,['pending','pay_offline','send_otp','open_url','success'],true)) {
            if($status==='success') { $checked=$this->verifyPaystack($tx);if(($checked['status'] ?? '')==='success') return Response::json(['status'=>'success','reference'=>$tx['reference'],'display_text'=>$data['display_text'] ?? 'Dial the prompt on your phone and enter your MoMo PIN.']); }
            return Response::json(['status'=>'pending','reference'=>$tx['reference'],'display_text'=>$data['display_text'] ?? 'Dial the prompt on your phone and enter your MoMo PIN.','gateway_status'=>$status]);
        }
        return Response::json(['error'=>$res['message'] ?? $data['message'] ?? 'Could not send MoMo prompt'],400);
    }
    public function card(Request $r): Response
    {
        $tx=$this->transaction($r->str('reference'));if(!$tx || $tx['status']!=='awaiting_payment' || $tx['payment_method']!=='paystack') return Response::json(['error'=>'Transaction not found'],404);
        $res=Paystack::initializeCard(Auth::user()['email'],(int)round(TopupSettlement::chargeAmount((float)$tx['amount'])*100),$tx['reference'],$this->callback($r,'/wallet'));$data=$res['data'] ?? [];
        if(($res['status'] ?? false)===true && !empty($data['access_code'])) return Response::json(['access_code'=>$data['access_code'],'reference'=>$tx['reference']]);
        return Response::json(['error'=>$res['message'] ?? 'Could not start card checkout'],400);
    }
    private function verifyPaystack(array $tx): array
    {
        $res=Paystack::verifyTransaction($tx['paystack_ref'] ?: $tx['reference']);$data=$res['data'] ?? [];
        if(($res['status'] ?? false)===true && ($data['status'] ?? '')==='success') {
            if(strtoupper((string)($data['currency'] ?? ''))!=='GHS' || ($data['reference'] ?? '')!==($tx['paystack_ref'] ?: $tx['reference']) || !is_numeric($data['amount'] ?? null)) return ['status'=>'error','message'=>'Invalid payment confirmation'];
            return TopupSettlement::settle($tx['reference'],'paystack',(float)$data['amount']/100);
        }
        if(in_array($data['status'] ?? '',['failed','abandoned'],true)) return ['status'=>'failed','message'=>$data['gateway_response'] ?? 'Payment was cancelled'];
        return ['status'=>'pending','message'=>'Waiting for confirmation...'];
    }
    public function status(Request $r): Response
    {
        $ref=$r->str('reference');if(!preg_match('/^[A-Z0-9_\-]{8,48}$/i',$ref)) return Response::json(['status'=>'error','message'=>'Invalid reference'],400);
        $tx=$this->transaction($ref);if(!$tx) return Response::json(['status'=>'error','message'=>'Transaction not found'],404);
        if($tx['status']==='completed') return Response::json(['status'=>'success','reference'=>$tx['reference'],'amount'=>(float)$tx['amount']]);
        if(in_array($tx['status'],['failed','refunded'],true)) return Response::json(['status'=>'failed','message'=>'Payment failed']);
        return Response::json($tx['payment_method']==='paystack'?$this->verifyPaystack($tx):['status'=>'pending','message'=>'Waiting for confirmation...']);
    }
    public function momoOtp(Request $r): Response
    {
        $tx=$this->transaction($r->str('reference'));$otp=$r->str('otp');if(!$tx || $tx['payment_method']!=='paystack' || $tx['status']!=='awaiting_payment') return Response::json(['error'=>'Transaction not found'],404);
        if(!preg_match('/^\d{4,10}$/',$otp)) return Response::json(['error'=>'Enter the verification code sent by Paystack.'],400);
        $res=Paystack::submitMobileMoneyOtp($tx['reference'],$otp);if(($res['status'] ?? false)!==true) return Response::json(['error'=>$res['message'] ?? 'Paystack did not accept the code.'],400);
        $status=strtolower((string)($res['data']['status'] ?? ''));if($status==='success') $this->verifyPaystack($tx);
        return Response::json(['status'=>$status==='success'?'pending':$status,'reference'=>$tx['reference'],'display_text'=>$res['data']['display_text'] ?? 'Waiting for confirmation...']);
    }
    public function moolre(Request $r): Response
    {
        $raw=$r->post['amount'] ?? null;if(!is_numeric($raw) || !is_finite((float)$raw)) return Response::json(['error'=>'Invalid amount']);$amount=round((float)$raw,2);if($amount<1) return Response::json(['error'=>'Minimum top-up amount is GH₵1']);
        $ref=$r->str('reference');$ref=substr(trim(preg_replace('/[^A-Za-z0-9-]/','-',$ref),'-'),0,40) ?: 'TOPUP-'.strtoupper(bin2hex(random_bytes(4)));
        $existing=DB::one('SELECT * FROM transactions WHERE reference=?',[$ref]);if($existing && ((int)$existing['user_id']!==$this->uid() || $existing['payment_method']!=='moolre' || (float)$existing['amount']!==$amount || $existing['status']!=='awaiting_payment')) return Response::json(['error'=>'Reference already in use']);
        if(!$existing) $this->create($ref,$amount,'moolre');
        $payer=$r->str('payer',$r->str('phone',(string)(Auth::user()['phone'] ?: Auth::user()['email'])));
        $result=Moolre::createPaymentLink($amount,$ref,Auth::user()['email'],$this->callback($r,'/wallet/topup/moolre/verify?reference='.rawurlencode($ref)),null,$payer);
        return ($result['status'] ?? 0)===1?Response::json(['payment_url'=>$result['payment_url'],'reference'=>$ref]):Response::json(['error'=>$result['message'] ?? 'Failed to create payment']);
    }
    private function verifyMoolre(array $tx): array
    {
        $res=Moolre::verifyTransaction($tx['reference']);$data=$res['data'] ?? [];
        $state=strtolower((string)($data['transaction_status'] ?? $data['status'] ?? ''));
        if(($res['status'] ?? 0)!==1 || !in_array($state,['success','successful','completed','paid'],true) || !is_numeric($data['amount'] ?? null) || (isset($data['currency']) && strtoupper((string)$data['currency'])!=='GHS')) return ['status'=>'error','message'=>'Payment verification failed'];
        $ref=$data['externalref'] ?? $data['reference'] ?? $tx['reference'];if($ref!==$tx['reference']) return ['status'=>'error','message'=>'Invalid payment reference'];
        return TopupSettlement::settle($tx['reference'],'moolre',$data['amount']);
    }
    public function moolreVerify(Request $r): Response
    {
        $ref=$r->str('reference');if(!$ref) return redirect('/wallet/topup','error','Invalid payment data');$tx=$this->transaction($ref);
        if(!$tx || $tx['payment_method']!=='moolre') return redirect('/wallet/topup','error','Payment verification failed. Please try again.');
        $res=$this->verifyMoolre($tx);if(($res['status'] ?? '')!=='success') return redirect('/wallet/topup','error','Payment verification failed. Please try again.');
        $amount=number_format((float)$tx['amount'],2);return redirect('/wallet','completed',($res['message']==='already credited'?"✅ GH₵$amount was already added to your wallet.":"✅ GH₵$amount added to your wallet!"));
    }
    public function verify(Request $r): Response
    {
        $ref=$r->str('reference');$amount=$r->str('amount','0');$provider=strtolower($r->str('payment_provider','paystack'));
        if(!$ref || !$amount) return redirect('/wallet/topup','error','Invalid payment data');if(!is_numeric($amount) || (float)$amount<=0) return redirect('/wallet/topup','error','Invalid amount');
        $tx=$this->transaction($ref);if(!$tx || $tx['payment_method']!==$provider) return redirect('/wallet/topup','error','Payment verification failed. Please try again.');
        $res=$provider==='paystack'?$this->verifyPaystack($tx):($provider==='moolre'?$this->verifyMoolre($tx):['status'=>'error']);
        if(($res['status'] ?? '')!=='success') return redirect('/wallet/topup','error','Payment verification failed. Please try again.');$value=number_format((float)$tx['amount'],2);
        if ($res['message'] !== 'already credited') {
            try {
                if (class_exists(\App\Services\Mailer::class)) \App\Services\Mailer::send(Auth::user()['email'],'? Wallet Top-Up Successful ? GH?'.$value,'<h2>? Top-Up Successful</h2><p>Amount Added: GH?'.e($value).'</p><p>Reference: '.e($ref).'</p>');
                $user=DB::one('SELECT phone FROM users WHERE id=?',[$this->uid()]);
                if (!empty($user['phone']) && class_exists(\App\Services\Sms::class)) \App\Services\Sms::sendTopupConfirmation($user['phone'],(float)$tx['amount'],(float)($res['balance'] ?? 0),$ref);
            } catch (\Throwable $e) { error_log('Topup notification error: '.$e->getMessage()); }
        }
        return redirect('/wallet','completed',($res['message']==='already credited'?"✅ GH₵$value was already added to your wallet.":"✅ GH₵$value added to your wallet!"));
    }
    public function test(Request $r): Response
    {
        if(!Auth::isAdmin()) return redirect('/dashboard','error','Unauthorized');$amount=$r->str('amount','1');$amount=is_numeric($amount)?round((float)$amount,2):1.0;if($amount<=0) return redirect('/wallet','error','Invalid amount');
        $ref='TST'.strtoupper(bin2hex(random_bytes(7)));$this->create($ref,$amount,'test');$res=TopupSettlement::settle($ref,'test',$amount);return redirect('/wallet',($res['status']==='success'?'completed':'error'),($res['status']==='success'?sprintf('✅ Test topup of GH₵%.2f successful!',$amount):'Test topup failed'));
    }
}
