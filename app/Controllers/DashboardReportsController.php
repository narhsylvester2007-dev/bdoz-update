<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\{App,Auth,DB,Request,Response,Session};

final class DashboardReportsController
{
    private function uid(): int
    {
        $user=Auth::user(); return $user['role']==='admin' ? (int)(DB::val("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1") ?: $user['id']) : (int)$user['id'];
    }
    private function render(string $name,array $data=[]): Response
    {
        $user=Auth::user();
        return view('dashboard/'.$name,$data+['user'=>$user,'wallet_balance'=>DB::val('SELECT balance FROM wallets WHERE user_id = ?',[$this->uid()]) ?: 0,'active'=>$name],'layouts/dashboard');
    }
    public function transactions(Request $req): Response
    {
        return $this->render('transactions',['pageTitle'=>'Transactions','transactions'=>DB::all('SELECT * FROM transactions WHERE user_id = ? ORDER BY created_at DESC',[$this->uid()])]);
    }
    public function wallet(Request $req): Response
    {
        return $this->render('wallet',['pageTitle'=>'Wallet','recent_txs'=>DB::all('SELECT * FROM transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT 10',[$this->uid()]),'earnings'=>DB::all('SELECT * FROM earnings WHERE user_id = ? ORDER BY created_at DESC LIMIT 10',[Auth::id()])]);
    }
    public function earnings(Request $req): Response
    {
        if (!in_array(Auth::user()['role'],['agent','subagent'],true)) return redirect('/');
        $page=max(1,$req->int('page',1)); $offset=($page-1)*20;
        $items=DB::all("SELECT e.*, t.reference, t.network, t.volume FROM earnings e JOIN transactions t ON t.id=e.transaction_id WHERE e.user_id = ? ORDER BY e.created_at DESC LIMIT 20 OFFSET $offset",[Auth::id()]);
        return $this->render('earnings_history',['pageTitle'=>'Earnings History','earnings'=>$items,'page'=>$page,'pages'=>(int)ceil((int)DB::val('SELECT COUNT(*) FROM earnings WHERE user_id = ?',[Auth::id()])/20),'total'=>DB::val('SELECT SUM(amount) FROM earnings WHERE user_id = ?',[Auth::id()]) ?: 0]);
    }
    public function export(Request $req): Response
    {
        $sql="SELECT * FROM transactions WHERE user_id = ? AND network != 'TOPUP'"; $args=[$this->uid()];
        foreach (['from'=>'>=','to'=>'<='] as $name=>$op) {
            $value=$req->str($name); $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$value,new \DateTimeZone('UTC'));
            if ($date && $date->format('Y-m-d')===$value) { if ($name==='to') $date=$date->modify('+1 day'); $sql.=" AND created_at $op ?"; $args[]=$date->format('Y-m-d H:i:s'); }
        }
        $rows=DB::all($sql.' ORDER BY created_at DESC',$args); $stream=fopen('php://memory','w+');
        fputcsv($stream,['Reference','Network','Volume','Recipient','Amount','Cost','Status','Method','Date']);
        foreach ($rows as $tx) fputcsv($stream,[$tx['reference'],$tx['network'],$tx['volume'],$tx['recipient'],(float)$tx['amount'],(float)($tx['cost'] ?: 0),$tx['status'],$tx['payment_method'],$tx['created_at']]);
        rewind($stream); $csv=stream_get_contents($stream); fclose($stream);
        return Response::download($csv,'transactions_'.gmdate('Ymd').'.csv','text/csv');
    }
    public function subagents(Request $req): Response
    {
        if (!in_array(Auth::user()['role'],['admin','agent'],true)) return redirect('/');
        $users=DB::all('SELECT * FROM users WHERE parent_id = ? ORDER BY created_at DESC',[Auth::id()]); $stats=[];
        foreach ($users as $user) $stats[$user['id']]=DB::one("SELECT COUNT(*) AS orders, COALESCE(SUM(amount),0) AS sales FROM transactions WHERE user_id = ? AND status = 'completed' AND network != 'TOPUP'",[$user['id']]);
        return $this->render('my_subagents',['pageTitle'=>'My Subagents','subagents'=>$users,'stats'=>$stats,'referral_link'=>'/register?ref='.rawurlencode(str_replace(' ','-',Auth::user()['username']))]);
    }
    public function subagentOrders(Request $req): Response
    {
        if (!in_array(Auth::user()['role'],['admin','agent'],true)) return redirect('/');
        $id=$req->param('user_id',''); if (!ctype_digit($id)) return App::notFound($req);
        $subagent=DB::one('SELECT * FROM users WHERE id = ? AND parent_id = ?',[(int)$id,Auth::id()]); if (!$subagent) return App::notFound($req);
        return $this->render('subagent_orders',['pageTitle'=>'Subagent Orders','subagent'=>$subagent,'orders'=>DB::all("SELECT * FROM transactions WHERE user_id = ? AND network != 'TOPUP' ORDER BY created_at DESC",[$id])]);
    }
    public function agentOrders(Request $req): Response
    {
        $user=Auth::user(); if (!in_array($user['role'],['admin','agent','subagent'],true)) return redirect('/');
        Session::set('visited_orders',gmdate('c'));
        $tab=$user['role']==='subagent' ? 'own' : $req->str('tab',$user['role']==='admin' ? 'own' : 'link');
        $sql="network != 'TOPUP'"; $args=[];
        if ($user['role']==='subagent' || $tab==='own') { $sql.=' AND user_id = ?'; $args[]=$this->uid(); }
        elseif ($tab==='subagent') { $sql.=' AND user_id IN (SELECT id FROM users WHERE '.($user['role']==='admin' ? "role = 'subagent'" : 'parent_id = ?').')'; if ($user['role']!=='admin') $args[]=$user['id']; }
        elseif ($user['role']==='admin') $sql.=" AND payment_method = 'paystack'";
        else { $sql.=' AND sold_by = ?'; $args[]=$user['id']; }
        $volumeRows=DB::all('SELECT DISTINCT volume FROM transactions WHERE '.$sql.' ORDER BY volume',$args);
        $filters=['status'=>$req->str('status'),'network'=>strtoupper($req->str('network')),'volume'=>$req->str('volume'),'q'=>$req->str('q')];
        foreach (['status','network','volume'] as $name) if ($filters[$name]!=='') { $sql.=" AND $name = ?"; $args[]=$filters[$name]; }
        if ($filters['q']!=='') { $sql.=' AND (LOWER(reference) LIKE ? OR LOWER(recipient) LIKE ?)'; $args[]='%'.strtolower($filters['q']).'%'; $args[]='%'.strtolower($filters['q']).'%'; }
        $orders=DB::all('SELECT * FROM transactions WHERE '.$sql.' ORDER BY created_at DESC',$args); $revenue=0; $cost=0;
        foreach ($orders as $order) if ($order['status']==='completed') { $revenue+=(float)$order['amount']; $cost+=(float)$order['cost']; }
        return $this->render('agent_orders',['pageTitle'=>'My Orders','orders'=>$orders,'tab'=>$tab,'filters'=>$filters,'bundle_volumes'=>array_column($volumeRows,'volume'),'total_revenue'=>$revenue,'total_cost'=>$cost,'total_profit'=>$revenue-$cost]);
    }
}
