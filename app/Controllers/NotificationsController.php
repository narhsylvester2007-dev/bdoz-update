<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\{App,Auth,DB,Request,Response,Session};

final class NotificationsController
{
    public function notifications(Request $req): array
    {
        $id = Auth::id();
        $rows = DB::all('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 20',[$id]);
        return ['unread'=>(int) DB::val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0',[$id]), 'notifications'=>array_map(static fn($n)=>['id'=>(int)$n['id'],'message'=>$n['message'],'type'=>$n['type'],'link'=>$n['link'],'is_read'=>(bool)$n['is_read'],'date'=>gmdate('d M H:i',strtotime($n['created_at']))],$rows)];
    }
    public function read(Request $req): array
    {
        $id = $req->post['id'] ?? null;
        if ($id) DB::exec('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND id = ?', [Auth::id(),$id]);
        else DB::exec('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0', [Auth::id()]);
        return ['status'=>'ok'];
    }
    public function announcements(Request $req): array
    {
        return array_map(static fn($a)=>['id'=>(int)$a['id'],'message'=>$a['message'],'type'=>$a['type']], DB::all('SELECT id,message,type FROM announcements WHERE is_active = 1 AND (expires_at IS NULL OR expires_at > ?) ORDER BY created_at DESC',[DB::now()]));
    }
    public function adminAnnouncements(Request $req): Response
    {
        if (!Auth::isAdmin()) return redirect('/');
        if ($req->method === 'POST') {
            $msg = $req->str('message'); $expires = $req->str('expires');
            if ($msg !== '') {
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$expires,new \DateTimeZone('UTC'));
                $exp = $date && $date->format('Y-m-d\TH:i') === $expires ? $date->format('Y-m-d H:i:s') : null;
                DB::insert('announcements',['message'=>$msg,'type'=>$req->str('type','info'),'expires_at'=>$exp,'created_at'=>DB::now()]); Session::flash('completed','Announcement posted');
            }
            return redirect('/admin/announcements');
        }
        return view('notifications/announcements',['announcements'=>DB::all('SELECT * FROM announcements ORDER BY created_at DESC LIMIT 50'),'pageTitle'=>'Announcements','active'=>'admin_announcements'],'layouts/dashboard');
    }
    public function toggle(Request $req): Response
    {
        if (!Auth::isAdmin()) return Response::json(['error'=>'Unauthorized'],403);
        $id = $req->param('id'); if (!ctype_digit((string)$id)) return App::notFound($req);
        $row = DB::one('SELECT id,is_active FROM announcements WHERE id = ?',[$id]); if (!$row) return App::notFound($req);
        DB::update('announcements',['is_active'=>!(bool)$row['is_active']],'id = ?',[$id]); return redirect('/admin/announcements');
    }
    public function delete(Request $req): Response
    {
        if (!Auth::isAdmin()) return Response::json(['error'=>'Unauthorized'],403);
        $id = $req->param('id'); if (!ctype_digit((string)$id) || !DB::val('SELECT 1 FROM announcements WHERE id = ?',[$id])) return App::notFound($req);
        DB::exec('DELETE FROM announcements WHERE id = ?',[$id]); Session::flash('completed','Announcement deleted'); return redirect('/admin/announcements');
    }
    public function manifest(Request $req): Response
    {
        $icons=[]; foreach ([48,72,96,128,144,152,167,180,192,512] as $size) $icons[]=['src'=>setting('brand_logo_url','/static/logo.png') ?: '/static/logo.png','sizes'=>"{$size}x{$size}",'type'=>'image/png','purpose'=>'any maskable'];
        $response = Response::json(['name'=>setting('brand_name'),'short_name'=>setting('brand_short'),'description'=>'Buy and sell data bundles easily','start_url'=>'/','scope'=>'/','display'=>'standalone','orientation'=>'portrait','background_color'=>'#0f172a','theme_color'=>setting('brand_primary'),'icons'=>$icons]);
        $response->headers['Content-Type']='application/manifest+json'; return $response;
    }
    public function health(Request $req): Response
    {
        try { DB::val('SELECT 1'); return Response::json(['status'=>'ok','db'=>'connected']); }
        catch (\Throwable $e) { return Response::json(['status'=>'error','db'=>$e->getMessage()],500); }
    }
    private function board(?string $since = null, ?string $until = null): array
    {
        $where="t.status = 'completed' AND t.network != 'TOPUP'"; $p=[]; $ew='1=1'; $ep=[];
        if ($since) { $where.=' AND t.created_at >= ?'; $p[]=$since; $ew.=' AND created_at >= ?'; $ep[]=$since; }
        if ($until) { $where.=' AND t.created_at <= ?'; $p[]=$until; $ew.=' AND created_at <= ?'; $ep[]=$until; }
        return DB::all("SELECT u.username,u.role,SUM(t.amount) AS sales,COUNT(t.id) AS orders,COALESCE((SELECT SUM(amount) FROM earnings WHERE user_id = u.id AND $ew),0) AS earnings FROM users u JOIN transactions t ON (t.user_id = u.id OR t.sold_by = u.id) WHERE u.role = 'agent' AND $where GROUP BY u.id,u.username,u.role ORDER BY sales DESC LIMIT 20",array_merge($ep,$p));
    }
    public function leaderboard(Request $req): Response
    {
        $now=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
        $week=$now->modify('monday this week')->setTime(0,0)->format('Y-m-d H:i:s'); $month=$now->modify('first day of this month')->setTime(0,0)->format('Y-m-d H:i:s');
        $boards=['This Week'=>$this->board($week),'This Month'=>$this->board($month),'All Time'=>$this->board()];
        if (isset($req->query['month'],$req->query['year']) && is_numeric($req->query['month']) && is_numeric($req->query['year'])) {
            $m=max(1,min(12,(int)$req->query['month'])); $y=(int)$req->query['year'];
            if ($y>=1 && $y<=9999) { $start=sprintf('%04d-%02d-01 00:00:00',$y,$m); $end=(new \DateTimeImmutable($start,new \DateTimeZone('UTC')))->modify('last day of this month')->setTime(23,59,59)->format('Y-m-d H:i:s'); $boards['Selected Month']=$this->board($start,$end); }
        }
        return view('notifications/leaderboard',['boards'=>$boards,'showEarnings'=>Auth::isAdmin(),'pageTitle'=>'Leaderboard','active'=>'leaderboard'],'layouts/dashboard');
    }
    public function analytics(Request $req): Response
    {
        if (!Auth::isAdmin()) return redirect('/');
        $week=gmdate('Y-m-d H:i:s',time()-7*86400); $month=gmdate('Y-m-d H:i:s',time()-30*86400);
        $summary=static fn($since)=>DB::one("SELECT COALESCE(SUM(amount),0) AS revenue,COALESCE(SUM(cost),0) AS cost FROM transactions WHERE status = 'completed' AND network != 'TOPUP' AND created_at >= ?",[$since]);
        $agents=DB::all("SELECT u.username,SUM(t.amount) AS total,SUM(t.amount-COALESCE(t.cost,0)) AS earnings,COUNT(t.id) AS orders FROM users u JOIN transactions t ON (t.user_id=u.id OR t.sold_by=u.id) WHERE u.role='agent' AND t.status='completed' AND t.network!='TOPUP' GROUP BY u.id,u.username ORDER BY total DESC LIMIT 10");
        $networks=DB::all("SELECT network,COUNT(*) AS cnt,SUM(amount) AS rev FROM transactions WHERE status='completed' AND network!='TOPUP' GROUP BY network");
        $daily=DB::all("SELECT DATE(created_at) AS day,SUM(amount) AS rev,SUM(cost) AS cost FROM transactions WHERE status='completed' AND network!='TOPUP' AND created_at >= ? GROUP BY DATE(created_at) ORDER BY day",[$month]);
        return view('notifications/analytics',['week'=>$summary($week),'month'=>$summary($month),'agents'=>$agents,'networks'=>$networks,'daily'=>$daily,'pageTitle'=>'Analytics','active'=>'admin_analytics'],'layouts/dashboard');
    }
    public function orderStatus(Request $req): Response
    {
        if (!Auth::isAdmin()) return redirect('/');
        $raw=$req->query['days'] ?? 14; $days=is_numeric($raw)?max(1,min(90,(int)$raw)):14;
        $now=new \DateTimeImmutable('now',new \DateTimeZone('UTC')); $since=$now->modify('-'.$days.' days');
        $statuses=['awaiting_payment','on_hold','pending','processing','completed','failed','refunded'];
        $rows=DB::all("SELECT DATE(created_at) AS day,status,COUNT(*) AS cnt FROM transactions WHERE network != 'TOPUP' AND created_at >= ? GROUP BY DATE(created_at),status ORDER BY day",[$since->format('Y-m-d H:i:s')]);
        $daily=[]; for ($date=$since->setTime(0,0);$date<=$now;$date=$date->modify('+1 day')) $daily[$date->format('Y-m-d')]=array_fill_keys($statuses,0);
        foreach ($rows as $row) if (isset($daily[$row['day']][$row['status']])) $daily[$row['day']][$row['status']]=(int)$row['cnt'];
        return view('notifications/order_status',['daily'=>$daily,'statuses'=>$statuses,'days'=>$days,'pageTitle'=>'Order Status','active'=>'admin_order_status'],'layouts/dashboard');
    }
    public function weekly(Request $req): Response { return $this->report($req,false); }
    public function monthly(Request $req): Response { return $this->report($req,true); }
    private function report(Request $req, bool $monthly): Response
    {
        if (!Auth::isAdmin()) return Response::json(['error'=>'Unauthorized'],403);
        $now=new \DateTimeImmutable('now',new \DateTimeZone('UTC')); $end=$now;
        if ($monthly) {
            $y=$req->post['year'] ?? $now->format('Y'); $m=$req->post['month'] ?? $now->format('n');
            if (!is_numeric($y)||!is_numeric($m)||(int)$y<2020||(int)$m<1||(int)$m>12||(int)$y>9999) { Session::flash('error','Invalid month or year.'); return redirect('/admin/analytics'); }
            $start=new \DateTimeImmutable(sprintf('%04d-%02d-01 00:00:00',(int)$y,(int)$m),new \DateTimeZone('UTC')); $end=$start->modify('last day of this month')->setTime(23,59,59); $label=$start->format('F Y');
        } else { $start=$now->modify('-7 days'); $label=$now->format('d M Y'); }
        $since=$start->format('Y-m-d H:i:s'); $until=$end->format('Y-m-d H:i:s');
        $where="status='completed' AND network!='TOPUP' AND created_at >= ?"; $params=[$since];
        if ($monthly) { $where.=' AND created_at <= ?'; $params[]=$until; }
        $row=DB::one("SELECT COALESCE(SUM(amount),0) AS revenue,COALESCE(SUM(cost),0) AS cost,COUNT(*) AS orders FROM transactions WHERE $where",$params);
        if ($monthly) {
            $agents=DB::all("SELECT u.username,u.role,SUM(t.amount) AS sales,COUNT(t.id) AS orders,SUM(COALESCE(t.amount-t.cost,0)) AS earnings FROM users u JOIN transactions t ON (t.user_id=u.id OR t.sold_by=u.id) WHERE u.role IN ('agent','subagent') AND t.status='completed' AND t.network!='TOPUP' AND t.created_at>=? AND t.created_at<=? GROUP BY u.id,u.username,u.role ORDER BY sales DESC LIMIT 10",[$since,$until]);
            $networks=DB::all("SELECT network,COUNT(*) AS cnt,SUM(amount) AS rev FROM transactions WHERE $where GROUP BY network ORDER BY rev DESC",$params);
        } else {
            $agents=DB::all('SELECT u.username,SUM(e.amount) AS total FROM users u JOIN earnings e ON e.user_id=u.id WHERE e.created_at>=? GROUP BY u.id,u.username ORDER BY total DESC LIMIT 5',[$since]);
            $networks=[];
        }
        $email=\App\Core\Env::get('MAIL_USERNAME',''); $error=$monthly?'Admin email not configured':'MAIL_USERNAME not set';
        if ($email!=='') {
            $html=\App\Core\View::partial($monthly?'notifications/email_monthly':'notifications/email_weekly',compact('now','start','label','row','agents','networks'));
            [$ok,$error]=\App\Services\Mailer::send($email,($monthly?'Monthly Report — ':'Weekly Report — ').$label,$html);
        } else $ok=false;
        $message=$ok ? ($monthly?'Monthly report for '.$label.' sent successfully':'Weekly report sent') : $error;
        Session::flash($ok?'completed':'error',$monthly ? (($ok?'✅ ':'❌ ').$message) : $message); return redirect('/admin/analytics');
    }
}
