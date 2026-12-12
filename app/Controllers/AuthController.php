<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\{Auth,DB,Env,Request,Response,Session};
use App\Services\{Mailer,PasswordHasher};

final class AuthController
{
    private function email(string $email): string
    {
        $email = strtolower(trim($email));
        if (!str_contains($email, '@')) return $email;
        [$local,$domain] = explode('@', $email, 2);
        if ($domain === 'gmail.com') $local = explode('+', str_replace('.', '', $local), 2)[0];
        return $local.'@'.$domain;
    }
    private function referrer(string $ref): ?array
    {
        if ($ref === '') return null;
        return DB::one('SELECT * FROM users WHERE LOWER(username) = ? LIMIT 1', [strtolower(str_replace('-', ' ', $ref))])
            ?? DB::one('SELECT * FROM users WHERE LOWER(username) = ? LIMIT 1', [strtolower($ref)]);
    }
    private function existsEmail(string $email): bool
    {
        return (bool) (DB::val('SELECT 1 FROM users WHERE LOWER(email) = ?', [$email]) || DB::val('SELECT 1 FROM storefront_agents WHERE LOWER(email) = ?', [$email]));
    }
    private function screen(string $name, array $data = []): Response
    {
        return view('auth/'.$name, $data + ['pageTitle'=>ucwords(str_replace('_', ' ', $name)), 'admin_slug'=>DB::val("SELECT username FROM users WHERE role = 'admin' LIMIT 1")]);
    }
    public function login(Request $req): Response
    {
        if (Auth::check()) return redirect('/');
        if ($req->method === 'POST') {
            $user = DB::one('SELECT * FROM users WHERE email = ? LIMIT 1', [$this->email($req->str('email'))]);
            if ($user && Auth::verifyPassword($user, (string) ($req->post['password'] ?? ''))) {
                if (!(int) $user['is_active']) return $this->screen('deactivated');
                if (!(int) $user['is_approved'] && $user['role'] !== 'admin') return $this->screen('pending');
                if (!DB::val('SELECT 1 FROM wallets WHERE user_id = ?', [$user['id']])) DB::insert('wallets', ['user_id'=>$user['id'],'balance'=>0,'updated_at'=>DB::now()]);
                Session::forget('login_attempts');
                try { DB::insert('login_history', ['user_id'=>$user['id'], 'ip_address'=>substr(trim(explode(',', $req->header('X-Forwarded-For') ?? $req->ip())[0]),0,45), 'user_agent'=>substr((string) $req->header('User-Agent'),0,300), 'created_at'=>DB::now()]); } catch (\Throwable) {}
                if ((int) $user['two_fa_enabled']) {
                    $code = (string) random_int(100000,999999);
                    $id = DB::insert('otp_codes', ['user_id'=>$user['id'],'code'=>$code,'expires_at'=>gmdate('Y-m-d H:i:s',time()+600),'used'=>0,'created_at'=>DB::now()]);
                    [$ok] = Mailer::send($user['email'], 'Your Login Code — '.setting('brand_name'), '<h2>Your Login Code</h2><p>Use this code to complete your login. It expires in 10 minutes.</p><strong>'.$code.'</strong>');
                    if (!$ok) { DB::update('otp_codes', ['used'=>1], 'id = ?', [$id]); Session::flash('error','Could not send a verification code. Please try again or contact support.'); return redirect('/login'); }
                    Session::set('otp_user_id', $user['id']); Session::flash('completed','A verification code has been sent to your email.'); return redirect('/verify-otp');
                }
                Auth::login($user); return redirect('/');
            }
            $attempts = (int) Session::get('login_attempts',0)+1; Session::set('login_attempts',$attempts);
            Session::flash('error', $attempts >= 3 ? 'Too many failed attempts. Please contact support to reset your password.' : 'Invalid email or password ('.(3-$attempts).' attempt'.((3-$attempts) === 1 ? '' : 's').' remaining)');
        } else Session::forget('login_attempts');
        return $this->screen('login',['show_support'=>(int) Session::get('login_attempts',0)>=3]);
    }
    public function register(Request $req): Response
    {
        $ref = $req->str('ref'); $referrer = $this->referrer($ref);
        if ($req->method === 'POST') {
            $step = $req->str('step','register');
            if ($step === 'register') {
                $username = $req->str('username'); $email = $this->email($req->str('email')); $password = (string) ($req->post['password'] ?? '');
                if ($this->existsEmail($email)) { Session::flash('error','Email already registered'); return $this->screen('register',compact('ref','referrer')); }
                if (DB::val('SELECT 1 FROM users WHERE LOWER(username) = ?', [strtolower($username)])) { Session::flash('error','Username already taken'); return $this->screen('register',compact('ref','referrer')); }
                $code = (string) random_int(100000,999999);
                Session::set('pending_reg',compact('username','email','password','ref','code'));
                [$ok,$error] = Mailer::send($email, 'Verify your email — '.setting('brand_name'), '<h2>Verify Your Email</h2><p>Enter this code to complete your registration. Expires in 10 minutes.</p><strong>'.$code.'</strong>');
                if (!$ok) { Session::flash('error','Could not send verification email: '.$error); return $this->screen('register',compact('ref','referrer')); }
                return $this->screen('verify_email',['email'=>$email,'ref'=>$ref,'referrer_name'=>$referrer['username'] ?? null]);
            }
            if ($step === 'verify') {
                $pending = Session::get('pending_reg');
                if (!is_array($pending)) { Session::flash('error','Session expired. Please register again.'); return redirect('/register'); }
                if (!hash_equals($pending['code'], $req->str('code'))) { Session::flash('error','Invalid code. Please try again.'); return $this->screen('verify_email',['email'=>$pending['email'],'ref'=>$pending['ref']]); }
                if ($this->existsEmail($pending['email'])) { Session::forget('pending_reg'); Session::flash('error','That email is already registered. Use a different email for BDOZ.'); return redirect('/register'); }
                $referrer = $this->referrer($pending['ref']);
                try {
                    DB::transaction(function () use ($pending,$referrer): void {
                        $id = DB::insert('users',['username'=>$pending['username'],'email'=>$pending['email'],'password_hash'=>PasswordHasher::hash($pending['password']),'role'=>$referrer ? 'subagent' : 'agent','is_approved'=>0,'parent_id'=>$referrer['id'] ?? null,'created_at'=>DB::now()]);
                        DB::insert('wallets',['user_id'=>$id,'balance'=>0,'updated_at'=>DB::now()]);
                    });
                } catch (\PDOException) { Session::forget('pending_reg'); Session::flash('error','Username or email already registered'); return redirect('/register'); }
                Session::forget('pending_reg');
                $adminEmail = Env::get('SUPPORT_EMAIL') ?: Env::get('MAIL_USERNAME');
                if ($adminEmail) Mailer::send($adminEmail, 'New Registration — '.$pending['username'], '<h2>New User Registered</h2><p>'.htmlspecialchars($pending['username']).' ('.htmlspecialchars($pending['email']).')</p>');
                Session::flash('completed', $referrer ? '✅ Email verified! Account created under '.$referrer['username'].'. Awaiting admin approval.' : '✅ Email verified! Account created. Awaiting admin approval.');
                return redirect('/login');
            }
        }
        return $this->screen('register',compact('ref','referrer'));
    }
    public function logout(Request $req): Response { Auth::logout(); return redirect('/login'); }
    public function otp(Request $req): Response
    {
        $id = Session::get('otp_user_id'); if (!$id) return redirect('/login');
        $user = DB::one('SELECT * FROM users WHERE id = ?', [$id]); if (!$user) return redirect('/login');
        if ($req->method === 'POST') {
            $otp = DB::one('SELECT * FROM otp_codes WHERE user_id = ? AND code = ? AND used = 0 AND expires_at > ? LIMIT 1', [$id,$req->str('code'),DB::now()]);
            if ($otp && DB::exec('UPDATE otp_codes SET used = 1 WHERE id = ? AND used = 0',[$otp['id']])) { Session::forget('otp_user_id'); Auth::login($user); return redirect('/'); }
            Session::flash('error','Invalid or expired code. Try again.');
        }
        return $this->screen('verify_otp');
    }
    private function token(string $email): string
    {
        $encode = static fn(string $v): string => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $payload = $encode((string) json_encode($email, JSON_UNESCAPED_SLASHES)).'.'.$encode(pack('N',time()));
        $key = hash_hmac('sha1', 'password-resetsigner', (string) Env::get('SECRET_KEY','dev-secret'), true);
        return $payload.'.'.$encode(hash_hmac('sha1',$payload,$key,true));
    }
    private function tokenEmail(string $token): ?string
    {
        $parts=explode('.',$token); if (count($parts)!==3 && count($parts)!==4) return null;
        $signature=array_pop($parts); $timestamp=array_pop($parts); $payload=implode('.',$parts);
        $encode=static fn(string $v): string => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $key=hash_hmac('sha1','password-resetsigner',(string) Env::get('SECRET_KEY','dev-secret'),true);
        if (!hash_equals($encode(hash_hmac('sha1',$payload.'.'.$timestamp,$key,true)),$signature)) return null;
        $bytes=base64_decode(strtr($timestamp,'-_','+/'),true); if ($bytes===false || strlen($bytes)>8 || $bytes==='') return null;
        $stamp=0; foreach (str_split($bytes) as $byte) $stamp=($stamp<<8)|ord($byte);
        if ($stamp>time() || $stamp<time()-1800) return null;
        $compressed=str_starts_with($payload,'.'); if ($compressed) $payload=substr($payload,1);
        $raw=base64_decode(strtr($payload,'-_','+/'),true); if ($raw===false) return null;
        if ($compressed) { $raw=@gzuncompress($raw); if ($raw===false) return null; }
        $email=json_decode($raw,true); return is_string($email)?$email:null;
    }
    public function forgot(Request $req): Response
    {
        if ($req->method === 'POST') {
            $email = $this->email($req->str('email')); $user = DB::one('SELECT * FROM users WHERE email = ?',[$email]);
            if ($user) {
                $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) ($req->server['HTTP_HOST'] ?? 'localhost'));
                $scheme = (!empty($req->server['HTTPS']) && $req->server['HTTPS'] !== 'off') ? 'https' : 'http';
                $url = $scheme.'://'.$host.'/reset-password/'.$this->token($email);
                [$ok,$error] = Mailer::send($email,'Reset Your Password - '.setting('brand_name'),'<h2>Password Reset</h2><p>This link expires in 30 minutes.</p><a href="'.htmlspecialchars($url,ENT_QUOTES).'">Reset Password</a>');
                if (!$ok) { Session::flash('error','Could not send email: '.$error); return $this->screen('forgot_password'); }
            }
            Session::flash('completed','If that email exists, a reset link has been sent.'); return redirect('/login');
        }
        return $this->screen('forgot_password');
    }
    public function reset(Request $req): Response
    {
        $token = (string) $req->param('token'); $email = $this->tokenEmail($token);
        if ($email === null) { Session::flash('error','Reset link is invalid or has expired.'); return redirect('/forgot-password'); }
        $user = DB::one('SELECT * FROM users WHERE email = ?',[$email]); if (!$user) return \App\Core\App::notFound($req);
        if ($req->method === 'POST') {
            $password = (string) ($req->post['password'] ?? ''); $confirm = (string) ($req->post['confirm'] ?? '');
            if (strlen($password)<6) Session::flash('error','Password must be at least 6 characters');
            elseif ($password !== $confirm) Session::flash('error','Passwords do not match');
            else { DB::update('users',['password_hash'=>PasswordHasher::hash($password)],'id = ?',[$user['id']]); Session::flash('completed','Password updated! Please log in.'); return redirect('/login'); }
        }
        return $this->screen('reset_password',['token'=>$token]);
    }
}