<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\{App,Auth,DB,Env,Request,Response,Session,Settings};
use App\Services\{Mailer,Paystack,WithdrawalDatamart};
final class WithdrawalController
{
    private function walletId(): int { return Auth::isAdmin()?(int)(DB::val("SELECT id FROM users WHERE role='admin' ORDER BY id LIMIT 1") ?: Auth::id()):Auth::id(); }
    private function amount(mixed $value): ?float { if(!is_numeric($value) || !is_finite((float)$value)) return null;return round((float)$value,2); }
    private function fee(float $amount): float { return round($amount*0.025,2,PHP_ROUND_HALF_EVEN); }
    private function minimum(): float { $x=(float)Settings::get('withdrawal_min','20');return $x>0?$x:20; }
    private function admin(): bool { return Auth::isAdmin(); }
    private function wallet(): array { return DB::one('SELECT * FROM wallets WHERE user_id=?',[$this->walletId()]) ?? ['balance'=>0,'commission_balance'=>0]; }
    private function mail(string $to,string $subject,string $html): void { try { if(class_exists(Mailer::class)) Mailer::send($to,$subject,$html); } catch(\Throwable $e) { error_log('Withdrawal email error: '.$e->getMessage()); } }
    public function index(Request $r): Response
    {
        Session::set('visited_withdrawals',gmdate('c'));$token=bin2hex(random_bytes(16));Session::set('commission_transfer_token',$token);$wallet=$this->wallet();
        return view('dashboard/withdrawal',['pageTitle'=>'Withdraw','active'=>'withdrawal.index','requests'=>DB::all('SELECT * FROM withdrawal_requests WHERE user_id=? ORDER BY created_at DESC',[Auth::id()]),'min'=>$this->minimum(),'wallet_balance'=>$wallet['balance'],'commission_balance'=>Auth::isAdmin()?0:$wallet['commission_balance'],'withdrawal_notice'=>Settings::get('withdrawal_notice',''),'withdrawal_limit'=>Settings::get('withdrawal_limit','0'),'commission_transfer_limit'=>Settings::get('commission_transfer_limit','0'),'transfer_token'=>$token],'layouts/dashboard');
    }
    public function requestWithdrawal(Request $r): Response
    {
        $amount=$this->amount($r->str('amount','0'));$number=$r->str('momo_number');$network=$r->str('momo_network');
        if($amount===null) return redirect('/withdraw','error','Invalid amount');
        if($amount<$this->minimum()) return redirect('/withdraw','error','Minimum withdrawal is GH₵'.number_format($this->minimum(),2,'.',''));
        $limit=(float)Settings::get('withdrawal_limit','0');if($limit>0 && $amount>$limit) return redirect('/withdraw','error',sprintf('Maximum withdrawal is GH₵%.2f',$limit));
        if(strlen($number)<10) return redirect('/withdraw','error','Enter a valid mobile money number');
        $code=(string)random_int(100000,999999);Session::set('withdrawal_otp',password_hash($code,PASSWORD_DEFAULT));Session::set('withdrawal_expiry',time()+600);Session::set('withdrawal_attempts',0);Session::set('withdrawal_data',['amount'=>$amount,'momo_number'=>$number,'momo_network'=>$network]);
        $brand=setting('brand_name');$this->mail(Auth::user()['email'],'🔐 Withdrawal OTP — '.$brand,'<h2>🔐 Withdrawal Verification</h2><p>Your OTP for withdrawing <strong>GH₵'.e(number_format($amount,2)).'</strong> to '.e($number).':</p><p style="font-size:36px;font-weight:bold;letter-spacing:8px">'.e($code).'</p><p>This code expires in 10 minutes. Do not share it.</p><p>Platform fee: GH₵'.e(number_format($this->fee($amount),2)).' (2.5%) will be charged separately.</p>');
        return redirect('/withdraw/verify-otp','info','📧 An OTP has been sent to your email. Enter it to confirm your withdrawal.');
    }
    public function otp(Request $r): Response
    {
        $hash=Session::get('withdrawal_otp');if(!$hash || time()>(int)Session::get('withdrawal_expiry',0)) { Session::forget('withdrawal_otp');Session::forget('withdrawal_data');return redirect('/withdraw','error','No pending withdrawal. Please start again.'); }
        if($r->method==='POST') {
            $code=$r->str('otp');if(!password_verify($code,$hash)) { $attempts=(int)Session::get('withdrawal_attempts',0)+1;Session::set('withdrawal_attempts',$attempts);if($attempts>=5){Session::forget('withdrawal_otp');Session::forget('withdrawal_data');return redirect('/withdraw','error','No pending withdrawal. Please start again.');} Session::flash('error','❌ Invalid OTP. Please try again.'); }
            else { $data=Session::pull('withdrawal_data',[]);Session::forget('withdrawal_otp');Session::forget('withdrawal_expiry');return $this->process($data); }
        }
        return view('dashboard/withdrawal_otp',['pageTitle'=>'Verify Withdrawal','active'=>'withdrawal.index'],'layouts/dashboard');
    }
    private function process(array $data): Response
    {
        $amount=(float)($data['amount'] ?? 0);$fee=$this->fee($amount);$total=round($amount+$fee,2);$uid=$this->walletId();$column=Auth::isAdmin()?'balance':'commission_balance';
        $id=DB::transaction(function() use ($data,$amount,$total,$uid,$column) {
            $changed=DB::exec('UPDATE wallets SET '.$column.'=COALESCE('.$column.',0)-?,updated_at=? WHERE user_id=? AND '.$column.'>=?',[$total,DB::now(),$uid,$total]);
            if(!$changed) return 0;
            return DB::insert('withdrawal_requests',['user_id'=>Auth::id(),'amount'=>$amount,'momo_number'=>$data['momo_number'],'momo_network'=>$data['momo_network'],'status'=>'pending','created_at'=>DB::now(),'updated_at'=>DB::now()]);
        });
        if(!$id) return redirect('/withdraw','error',sprintf('Insufficient %s balance. Required: GH₵%.2f (includes GH₵%.2f fee)',Auth::isAdmin()?'wallet':'commission',$total,$fee));
        $this->mail((string)Env::get('SUPPORT_EMAIL',''),'New Withdrawal Request #'.$id.' — GH₵'.$amount,'<h2>New Withdrawal Request</h2><p>'.e(Auth::user()['username']).' requested GH₵'.e($amount).' to '.e($data['momo_number']).' ('.e($data['momo_network']).').</p>');
        return redirect('/withdraw','completed',sprintf('✅ Withdrawal request of GH₵%s submitted — GH₵%.2f fee charged. Admin will process shortly.',$amount,$fee));
    }
    public function transfer(Request $r): Response
    {
        if(!in_array(Auth::user()['role'],['agent','subagent'],true)) return redirect('/withdraw','error','Not available for your account type.');
        $token=Session::pull('commission_transfer_token','');if(!$token || !hash_equals($token,$r->str('transfer_token'))) return redirect('/withdraw','error','Duplicate request detected. Please try again.');
        $amount=$this->amount($r->str('amount','0'));if($amount===null) return redirect('/withdraw','error','Invalid amount.');if($amount<=0) return redirect('/withdraw','error','Amount must be greater than zero.');
        $limit=(float)Settings::get('commission_transfer_limit','0');if($limit>0 && $amount>$limit) return redirect('/withdraw','error',sprintf('Maximum transfer is GH₵%.2f per request.',$limit));
        $result=DB::transaction(function() use($amount) { if(!DB::one('SELECT id FROM wallets WHERE user_id=?',[Auth::id()])) return 'Wallet not found.';return DB::exec('UPDATE wallets SET commission_balance=COALESCE(commission_balance,0)-?,balance=balance+?,updated_at=? WHERE user_id=? AND commission_balance>=?',[$amount,$amount,DB::now(),Auth::id(),$amount])?'':'Insufficient commission balance.'; });
        if($result) return redirect('/withdraw','error',$result);return redirect('/withdraw','completed',sprintf('✅ GH₵%.2f moved from Commission to your Top-up Wallet.',$amount));
    }
    public function adminIndex(Request $r): Response
    {
        if(!$this->admin()) return redirect('/dashboard');Session::set('visited_withdrawals',gmdate('c'));
        $sql='SELECT w.*,u.username,u.email,u.role FROM withdrawal_requests w JOIN users u ON u.id=w.user_id';
        return view('dashboard/admin_withdrawals',['pageTitle'=>'Withdrawal Requests','active'=>'withdrawal.admin_withdrawals','pending'=>DB::all($sql." WHERE w.status='pending' ORDER BY w.created_at"),'history'=>DB::all($sql." WHERE w.status<>'pending' ORDER BY w.created_at DESC LIMIT 50"),'withdrawal_notice'=>Settings::get('withdrawal_notice',''),'withdrawal_limit'=>Settings::get('withdrawal_limit','0'),'withdrawal_min'=>Settings::get('withdrawal_min','20'),'commission_transfer_limit'=>Settings::get('commission_transfer_limit','0'),'withdrawal_method'=>Settings::get('withdrawal_method','manual')],'layouts/dashboard');
    }
    public function settings(Request $r): Response
    {
        if(!$this->admin()) return redirect('/dashboard');$path=basename($r->path);
        if($path==='notice'){ Settings::set('withdrawal_notice',$r->str('notice'));return redirect('/admin/withdrawals','completed','✅ Withdrawal notice updated'); }
        if($path==='method'){ $value=strtolower($r->str('withdrawal_method','manual'));if(!in_array($value,['manual','paystack','datamart'],true))$value='manual';Settings::set('withdrawal_method',$value);return redirect('/admin/withdrawals','completed','✅ Default withdrawal method set to '.$value); }
        $min=$path==='min';$val=$this->amount($r->str($min?'min':'limit',$min?'20':'0'));if($val===null) return redirect('/admin/withdrawals','error',$min?'Invalid minimum amount':'Invalid limit amount');
        if($min){if($val<=0)$val=20;Settings::set('withdrawal_min',(string)$val);return redirect('/admin/withdrawals','completed',sprintf('✅ Minimum withdrawal set to GH₵%.2f',$val));}
        $val=max(0,$val);$commission=$path==='commission-transfer-limit';Settings::set($commission?'commission_transfer_limit':'withdrawal_limit',(string)$val);$label=$commission?'Commission transfer limit':'Withdrawal limit';return redirect('/admin/withdrawals','completed',$val==0?'✅ '.$label.' cleared (no limit)':sprintf('✅ %s set to GH₵%.2f',$label,$val));
    }
    private function record(Request $r): ?array { $id=$r->param('wr_id','');return ctype_digit($id)?DB::one('SELECT w.*,u.username,u.email,u.role FROM withdrawal_requests w JOIN users u ON u.id=w.user_id WHERE w.id=?',[(int)$id]):null; }
    private function notifyApproved(array $wr): void { $this->mail($wr['email'],'✅ Withdrawal Approved — GH₵'.$wr['amount'],'<h2>✅ Withdrawal Approved</h2><p>Your withdrawal of GH₵'.e($wr['amount']).' to '.e($wr['momo_number']).' has been approved.</p>'); }
    public function approve(Request $r): Response
    {
        if(!$this->admin()) return Response::json(['error'=>'Unauthorized'],403);$wr=$this->record($r);if(!$wr)return App::notFound($r);$note=$r->str('note','Payment sent manually via mobile money');
        $count=DB::exec("UPDATE withdrawal_requests SET status='approved',note=?,updated_at=? WHERE id=? AND status='pending'",[$note,DB::now(),$wr['id']]);if(!$count)return redirect('/admin/withdrawals','error','Already processed');
        $this->notifyApproved($wr);return redirect('/admin/withdrawals','completed',"✅ Withdrawal #{$wr['id']} approved — GH₵{$wr['amount']} to {$wr['momo_number']} ({$wr['momo_network']})");
    }
    public function payout(Request $r): Response
    {
        if(!$this->admin()) return Response::json(['error'=>'Unauthorized'],403);$wr=$this->record($r);if(!$wr)return App::notFound($r);
        $paystack=str_ends_with($r->path,'approve-paystack');$network=strtoupper(trim($wr['momo_network']));$banks=['MTN'=>'MTN','AIRTELTIGO'=>'ATM','AT'=>'ATM','TELECEL'=>'VDF','TEL'=>'VDF','VODAFONE'=>'VDF'];
        if($paystack && !isset($banks[$network]))return redirect('/admin/withdrawals','error','Unsupported network for Paystack: '.$wr['momo_network']);
        if(!DB::exec("UPDATE withdrawal_requests SET status='processing',note=?,updated_at=? WHERE id=? AND status='pending'",[$paystack?'Paystack transfer in progress':'DataMart transfer in progress',DB::now(),$wr['id']]))return redirect('/admin/withdrawals','error','Already processed');
        if($paystack){
            $recipient=Paystack::createTransferRecipient($wr['username'],$wr['momo_number'],$banks[$network]);
            if(($recipient['status'] ?? false)!==true || empty($recipient['data']['recipient_code'])) { DB::update('withdrawal_requests',['status'=>'pending','note'=>null,'updated_at'=>DB::now()],'id=? AND status=?',[$wr['id'],'processing']);return redirect('/admin/withdrawals','error','❌ Paystack recipient error: '.($recipient['message'] ?? 'Failed')); }
            $result=Paystack::transfer((int)round((float)$wr['amount']*100),$recipient['data']['recipient_code'],'WD_'.$wr['id'],setting('brand_short').' Withdrawal #'.$wr['id']);
            $ok=($result['status'] ?? false)===true;$definitive=isset($result['_http']) && $result['_http']>=400 && $result['_http']<500;$note='Sent via Paystack — '.($result['data']['transfer_code'] ?? 'WD_'.$wr['id']).' ('.($result['data']['status'] ?? 'pending').')';$error='❌ Paystack transfer error: '.($result['message'] ?? 'Transfer failed');
        } else {
            $result=WithdrawalDatamart::send((float)$wr['amount'],$wr['momo_number'],$network,'WD_'.$wr['id'],$wr['username']);$ok=($result['status'] ?? '')==='success';$definitive=!empty($result['definitive']);$note='Sent via DataMart — '.($result['data']['reference'] ?? '');$error='❌ DataMart error: '.($result['message'] ?? 'DataMart withdrawal failed');
        }
        if(!$ok){if($definitive)DB::update('withdrawal_requests',['status'=>'pending','note'=>null,'updated_at'=>DB::now()],'id=? AND status=?',[$wr['id'],'processing']);else DB::update('withdrawal_requests',['note'=>'Transfer outcome unknown — reconcile before retrying','updated_at'=>DB::now()],'id=? AND status=?',[$wr['id'],'processing']);return redirect('/admin/withdrawals','error',$error.($definitive?'':' — outcome unknown; reconcile before retrying.'));}
        DB::update('withdrawal_requests',['status'=>'approved','note'=>$note,'updated_at'=>DB::now()],'id=? AND status=?',[$wr['id'],'processing']);$this->notifyApproved($wr);
        return redirect('/admin/withdrawals','completed',$paystack?"✅ GH₵{$wr['amount']} sent to {$wr['momo_number']} via Paystack — ".($result['data']['transfer_code'] ?? 'WD_'.$wr['id']):"✅ DataMart withdrawal created: GH₵{$wr['amount']} to {$wr['momo_number']}");
    }
    public function reject(Request $r): Response
    {
        if(!$this->admin())return Response::json(['error'=>'Unauthorized'],403);$wr=$this->record($r);if(!$wr)return App::notFound($r);$note=$r->str('note','Rejected by admin');
        $ok=DB::transaction(function() use($wr,$note) {
            if(!DB::exec("UPDATE withdrawal_requests SET status='rejected',note=?,updated_at=? WHERE id=? AND status='pending'",[$note,DB::now(),$wr['id']]))return false;
            $uid=$wr['role']==='admin'?(int)(DB::val("SELECT id FROM users WHERE role='admin' ORDER BY id LIMIT 1") ?: $wr['user_id']):(int)$wr['user_id'];$column=$wr['role']==='admin'?'balance':'commission_balance';
            if(!DB::exec('UPDATE wallets SET '.$column.'=COALESCE('.$column.',0)+?,updated_at=? WHERE user_id=?',[$wr['amount'],DB::now(),$uid])) throw new \RuntimeException('Refund wallet not found');return true;
        });
        if(!$ok)return redirect('/admin/withdrawals','error','Already processed');$this->mail($wr['email'],'❌ Withdrawal Rejected — GH₵'.$wr['amount'].' Refunded','<h2>❌ Withdrawal Rejected</h2><p>GH₵'.e($wr['amount']).' has been refunded. Reason: '.e($note).'</p>');return redirect('/admin/withdrawals','completed',"Withdrawal #{$wr['id']} rejected — GH₵{$wr['amount']} refunded to {$wr['username']}");
    }
}
