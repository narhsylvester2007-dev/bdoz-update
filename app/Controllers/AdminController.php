<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\Auth;
use App\Core\DB;
use App\Core\Request;
use App\Core\Response;
use App\Core\Settings;
final class AdminController
{
    private function audit(Request $req, string $action, ?string $target, ?string $detail): void
    {
        DB::insert('audit_logs', ['admin_id'=>Auth::id(),'action'=>$action,'target'=>$target,'detail'=>$detail,'ip_address'=>$req->ip(),'created_at'=>DB::now()]);
    }
    public function providers(Request $req): Response
    {
        $providers = ['elsbee','datamart','databosshub','browndatahub','datasika'];
        if ($req->method === 'POST') {
            DB::transaction(function () use ($req, $providers): void {
                foreach (['MTN','AT','TEL'] as $net) {
                    $value = strtolower($req->str('provider_'.$net, 'elsbee'));
                    Settings::set('provider_'.$net, in_array($value, $providers, true) ? $value : 'elsbee');
                }
                Settings::set('checker_available', $req->str('checker_available') === '1' ? '1' : '0');
                foreach (['sms_provider_delivery','sms_provider_topup'] as $key) {
                    $value = strtolower($req->str($key, 'arkesel'));
                    Settings::set($key, in_array($value, ['arkesel','wigal'], true) ? $value : 'arkesel');
                }
                $payment = strtolower($req->str('payment_provider', 'paystack'));
                Settings::set('payment_provider', in_array($payment, ['paystack','moolre'], true) ? $payment : 'paystack');
                foreach (['balance_alert_threshold'=>'50','sms_balance_alert_threshold'=>'50','admin_wallet_alert_threshold'=>'20'] as $key => $default) {
                    $value = $req->str($key, $default); if (is_numeric($value)) { Settings::set($key, $value); }
                }
                $details = $req->post; unset($details['_csrf']);
                $this->audit($req, 'provider_settings_updated', null, mb_substr(json_encode($details, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '', 0, 500));
            });
            return redirect('/admin/provider-settings', 'completed', '✅ Provider settings saved');
        }
        return view('admin/providers', ['pageTitle'=>'Provider Settings','active'=>'admin_provider_settings','providers'=>$providers], 'layouts/dashboard');
    }
    private function noCache(Response $response): Response
    {
        $response->headers['Cache-Control']='no-cache, no-store, must-revalidate'; $response->headers['Pragma']='no-cache'; $response->headers['Expires']='0'; return $response;
    }
    public function bundles(Request $req): Response
    {
        $admin=DB::one("SELECT id FROM users WHERE role='admin' ORDER BY id LIMIT 1");
        $bundles=$admin ? DB::all("SELECT * FROM bundle_prices WHERE owner_id=? AND price_type='base' ORDER BY network, volume", [$admin['id']]) : [];
        return $this->noCache(view('admin/bundles', ['pageTitle'=>'Bundle Status','active'=>'admin_bundle_status','bundles'=>$bundles], 'layouts/dashboard'));
    }
    public function toggleBundle(Request $req): Response
    {
        $net=strtoupper($req->str('network')); $volume=$req->str('volume'); $disabled=$req->str('disabled','0')==='1';
        if ($volume !== '') {
            $admin=DB::one("SELECT id FROM users WHERE role='admin' ORDER BY id LIMIT 1");
            if (!$admin) { return $this->noCache(redirect('/admin/bundle-status','error','Admin user not found')); }
            $existing=DB::val('SELECT 1 FROM bundle_prices WHERE owner_id=? AND network=? AND volume=? LIMIT 1',[$admin['id'],$net,$volume]);
            if (!$existing) { return $this->noCache(redirect('/admin/bundle-status','error','Bundle not found')); }
            $state=$disabled ? 'disabled' : 'enabled';
            DB::transaction(function () use ($req,$admin,$net,$volume,$disabled,$state): void {
                DB::exec('UPDATE bundle_prices SET is_active=? WHERE owner_id=? AND network=? AND volume=?',[(int)!$disabled,$admin['id'],$net,$volume]);
                DB::exec('UPDATE storefront_bundles SET is_active=? WHERE network=? AND volume=?',[(int)!$disabled,$net,$volume]);
                $this->audit($req,'bundle_toggle','bundle:'.$net.'_'.$volume,$state);
            });
            return $this->noCache(redirect('/admin/bundle-status','completed',"✅ $net $volume has been $state."));
        }
        if (!in_array($net,['MTN','AT','TEL'],true)) { return $this->noCache(redirect('/admin/bundle-status','error','Invalid network or bundle')); }
        $state=$disabled ? 'disabled' : 'enabled';
        DB::transaction(function () use ($req,$net,$disabled,$state): void { Settings::set('network_disabled_'.$net,$disabled?'1':'0'); $this->audit($req,'bundle_status_toggle','network:'.$net,$state); });
        return $this->noCache(redirect('/admin/bundle-status','completed',"✅ $net has been $state."));
    }
    public function adjustWallet(Request $req): Response
    {
        if (!Auth::isAdmin()) return Response::json(['error'=>'Unauthorized'],403);
        $id=$req->int('user_id'); $raw=$req->str('amount','0'); $type=$req->str('wallet_type','topup'); $action=$req->str('action','topup');
        if (!is_numeric($raw) || !is_finite((float)$raw) || (float)$raw<=0) return redirect('/admin/users');
        $amount=round((float)$raw,2); if ($amount<=0) return redirect('/admin/users');
        $field=$type==='topup'?'balance':'commission_balance'; $label=$type==='topup'?'Top-up':'Commission';
        return DB::transaction(function () use ($req,$id,$amount,$field,$label,$action): Response {
            $lock=DB::driver()==='mysql'?' FOR UPDATE':''; $wallet=DB::one('SELECT * FROM wallets WHERE user_id=?'.$lock,[$id]);
            if (!$wallet) return redirect('/admin/users');
            if ($action==='deduct' && (float)$wallet[$field]<$amount) return redirect('/admin/users','error','Cannot deduct more than current '.$label.' balance');
            DB::exec('UPDATE wallets SET '.DB::ident($field).' = COALESCE('.DB::ident($field).',0) '.($action==='deduct'?'-':'+').' ?,updated_at=? WHERE id=?',[$amount,DB::now(),$wallet['id']]);
            $text=number_format($amount,2,'.',''); $this->audit($req,$action==='deduct'?'wallet_deduct':'wallet_topup','user:'.$id,'GH?'.$text.($action==='deduct'?' from ':' to ').$label);
            return redirect('/admin/users','completed',($action==='deduct'?'Deducted GH?'.$text.' from ':'Added GH?'.$text.' to ').$label.' balance successfully');
        });
    }
    public function maintenance(Request $req): Response
    {
        if (!Auth::isAdmin()) return Response::json(['error'=>'Unauthorized'],403);
        $new=Settings::get('maintenance','0')==='1'?'0':'1'; Settings::set('maintenance',$new);
        return redirect('/',$new==='0'?'completed':'warning','?? Maintenance mode '.($new==='1'?'enabled':'disabled'));
    }
    public function widget(Request $req): Response
    {
        if (!Auth::isAdmin()) return Response::json(['error'=>'Unauthorized'],403);
        $widget=(string)$req->param('widget_name'); $key='widget_'.$widget.'_enabled'; $new=Settings::get($key,'1')==='1'?'0':'1'; Settings::set($key,$new);
        return redirect('/','completed','?? '.ucwords(str_replace('_',' ',$widget)).' widget '.($new==='1'?'enabled':'disabled'));
    }
    public function seasonal(Request $req): Response
    {
        if (!Auth::isAdmin()) return Response::json(['error'=>'Unauthorized'],403);
        $token=(string)\App\Core\Session::get('seasonal_theme_token',''); $submitted=$req->str('form_token');
        if ($token==='' || !hash_equals($token,$submitted)) return Response::json(['error'=>'The form expired. Reload the page and try again.'],403);
        try { $settings=\App\Services\Seasonal::validateSettings($req->post); } catch (\InvalidArgumentException $e) { return Response::json(['error'=>$e->getMessage()],400); }
        \App\Services\Seasonal::saveSettings('dashboard_seasonal_theme',$settings);
        return redirect('/','completed','Seasonal dashboard theme updated.');
    }
    public function users(Request $req): Response
    {
        \App\Core\Session::set('visited_users', gmdate('c'));
        $search=$req->str('q'); $role=$req->str('role'); $status=$req->str('status'); $where=[]; $params=[];
        if ($search !== '') { $where[]='(LOWER(username) LIKE ? OR LOWER(email) LIKE ?)'; $params[]='%'.strtolower($search).'%'; $params[]='%'.strtolower($search).'%'; }
        if ($role !== '') { $where[]='role=?'; $params[]=$role; }
        if ($status==='approved') { $where[]='is_approved=1'; } elseif ($status==='pending') { $where[]='is_approved=0'; } elseif ($status==='inactive') { $where[]='is_active=0'; }
        $users=DB::all('SELECT users.*, wallets.balance AS wallet_balance, wallets.commission_balance AS wallet_commission FROM users LEFT JOIN wallets ON wallets.user_id=users.id'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY users.created_at DESC',$params);
        return view('admin/users',['pageTitle'=>'Manage Users','active'=>'admin_users','users'=>$users,'search'=>$search,'role'=>$role,'status'=>$status],'layouts/dashboard');
    }
    private function user(Request $req): ?array
    {
        $id=(string)$req->param('user_id');
        return ctype_digit($id) ? DB::one('SELECT * FROM users WHERE id=?',[(int)$id]) : null;
    }
    public function toggleUser(Request $req): Response
    {
        $user=$this->user($req); if (!$user) { return Response::text('Not found',404); }
        if ($user['role']==='admin') { return redirect('/admin/users','error','Cannot deactivate admin account'); }
        $active=!(bool)$user['is_active']; $status=$active?'activated':'deactivated';
        DB::transaction(function () use ($req,$user,$active,$status): void { DB::update('users',['is_active'=>(int)$active],'id=?',[$user['id']]); $this->audit($req,'user_toggle_active','user:'.$user['id'],$user['username'].' '.$status); });
        return redirect('/admin/users','completed',$user['username'].' has been '.$status);
    }
    public function resetUserPassword(Request $req): Response
    {
        $user=$this->user($req); if (!$user) { return Response::text('Not found',404); }
        if ($user['role']==='admin') { return redirect('/admin/users','error','Cannot reset admin password'); }
        DB::transaction(function () use ($req,$user): void { DB::update('users',['password_hash'=>\App\Services\PasswordHasher::hash('0000')],'id=?',[$user['id']]); $this->audit($req,'admin_reset_password','user:'.$user['id'],$user['username']); });
        return redirect('/admin/users','completed',$user['username'].' password reset to 0000');
    }
    public function approveUser(Request $req): Response
    {
        $user=$this->user($req); if (!$user) { return Response::text('Not found',404); }
        DB::transaction(function () use ($req,$user): void {
            $code=$user['ussd_code'];
            if (!$code) {
                $available=[]; foreach(range(1000,9999) as $n) { $available[(string)$n]=true; }
                foreach(DB::all('SELECT ussd_code FROM users WHERE ussd_code IS NOT NULL') as $row) { unset($available[$row['ussd_code']]); }
                if (!$available) { throw new \RuntimeException('No USSD codes available.'); }
                $code=array_rand($available);
            }
            DB::update('users',['is_approved'=>1,'ussd_code'=>(string)$code],'id=?',[$user['id']]);
            $this->audit($req,'user_approved','user:'.$user['id'],$user['username']);
        });
        try {
            $brand=setting('brand_name'); $url=rtrim((string)\App\Core\Env::get('APP_URL',''),'/').'/login';
            \App\Services\Mailer::send($user['email'],'? Your Account Has Been Approved ? '.$brand,'<p>Hi <strong>'.e($user['username']).'</strong>,</p><p>Your account on <strong>'.e($brand).'</strong> has been approved.</p><p><a href="'.e($url).'">Log In Now ?</a></p>');
        } catch (\Throwable $e) { error_log('Approval email error: '.$e->getMessage()); }
        return redirect('/admin/users','completed',$user['username'].' approved successfully');
    }
    public function deleteUser(Request $req): Response
    {
        if (!Auth::isAdmin()) return Response::json(['error'=>'Unauthorized'],403);
        $user=$this->user($req); if (!$user) return Response::text('Not found',404);
        if ($user['role']==='admin') return redirect('/admin/users','error','Cannot delete admin account');
        try {
            DB::transaction(function () use ($req,$user): void {
                $id=$user['id'];
                foreach (['earnings','notifications','otp_codes','login_history','withdrawal_requests','checker_transactions'] as $table) DB::exec('DELETE FROM '.DB::ident($table).' WHERE user_id=?',[$id]);
                DB::exec('UPDATE transactions SET sold_by=NULL WHERE sold_by=?',[$id]);
                DB::exec('DELETE FROM earnings WHERE transaction_id IN (SELECT id FROM transactions WHERE user_id=?)',[$id]);
                DB::exec('DELETE FROM delivery_status_events WHERE transaction_id IN (SELECT id FROM transactions WHERE user_id=?)',[$id]);
                DB::exec('DELETE FROM transactions WHERE user_id=?',[$id]);
                DB::exec('UPDATE users SET parent_id=NULL WHERE parent_id=?',[$id]);
                DB::exec('DELETE FROM bundle_prices WHERE owner_id=?',[$id]);
                DB::exec('DELETE FROM audit_logs WHERE admin_id=?',[$id]);
                DB::exec('DELETE FROM wallets WHERE user_id=?',[$id]);
                DB::exec('DELETE FROM users WHERE id=?',[$id]);
                $this->audit($req,'user_deleted','user:'.$id,$user['username']);
            });
            return redirect('/admin/users','completed',$user['username'].' has been permanently deleted');
        } catch (\Throwable $e) { return redirect('/admin/users','error','Delete failed: '.$e->getMessage()); }
    }
    public function changeRole(Request $req): Response
    {
        $role=$req->str('role'); if (!in_array($role,['agent','subagent'],true)) { return redirect('/admin/users','error','Invalid role'); }
        $user=DB::one('SELECT * FROM users WHERE id=?',[$req->int('user_id')]);
        if ($user && $user['role']!=='admin') {
            DB::transaction(function () use ($req,$user,$role): void { DB::update('users',['role'=>$role],'id=?',[$user['id']]); $this->audit($req,'role_change','user:'.$user['id'],$user['username'].': '.$user['role'].' ? '.$role); });
            return redirect('/admin/users','completed',$user['username'].' is now a '.$role);
        }
        return redirect('/admin/users');
    }
    public function auditLog(Request $req): Response
    {
        $logs=DB::all('SELECT a.*, u.username FROM audit_logs a LEFT JOIN users u ON a.admin_id=u.id ORDER BY a.created_at DESC LIMIT 200');
        return view('admin/audit', ['pageTitle'=>'Audit Log','active'=>'admin_audit_log','logs'=>$logs], 'layouts/dashboard');
    }
}
