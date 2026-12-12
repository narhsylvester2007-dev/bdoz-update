<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\{Auth,DB,Request,Response,Settings};
use App\Services\{Commission,Provider,ElsBee};
final class PricingController
{
    private function owner(array $u): int { return $u['role']==='admin'?(int)(DB::val("SELECT id FROM users WHERE role='admin' ORDER BY id LIMIT 1")?:$u['id']):(int)$u['id']; }
    private function allowed(array $u,string $type): bool { return in_array($type, ['admin'=>['base','agent','api','customer'],'agent'=>['subagent','customer'],'subagent'=>['customer']][$u['role']]??[],true); }
    private function store(int $owner,string $network,string $volume,string $type,float $price): void
    {
        $row=DB::one('SELECT id FROM bundle_prices WHERE owner_id=? AND network=? AND volume=? AND price_type=?',[$owner,$network,$volume,$type]);
        if ($row) DB::update('bundle_prices',['price'=>$price,'is_active'=>1,'updated_at'=>DB::now()],'id=?',[$row['id']]);
        else DB::insert('bundle_prices',['owner_id'=>$owner,'network'=>$network,'volume'=>$volume,'price_type'=>$type,'price'=>$price,'is_active'=>1,'updated_at'=>DB::now()]);
    }
    public function index(Request $req): Response
    {
        $u=Auth::user(); $owner=$this->owner($u); $types=$u['role']==='admin'?['base','agent','api','customer']:['customer']; $prices=[];
        foreach($types as $type) $prices[$type]=DB::all('SELECT * FROM bundle_prices WHERE owner_id=? AND price_type=? ORDER BY network,volume',[$owner,$type]);
        $admin=DB::val("SELECT id FROM users WHERE role='admin' ORDER BY id LIMIT 1"); $costs=[]; $all=[];
        if ($admin && $u['role']!=='admin') foreach(\App\Services\SeasonalPrices::apply(DB::all("SELECT * FROM bundle_prices WHERE owner_id=? AND price_type='agent'",[$admin]),(int)$admin,'agent') as $p) $costs[$p['network'].'_'.$p['volume']]=(float)$p['price'];
        if ($u['role']==='admin' && $req->str('fetch_bundles')!=='') {
            foreach(['MTN','AT','TEL'] as $net) { $result=ElsBee::getBundles($net); foreach(($result['data']['bundles']??[]) as $b) { $id=trim((string)($b['plan_id']??$b['id']??''));$name=trim((string)($b['plan_name']??$b['name']??''));$plan=$id?:$name;if($plan!=='')$all[$net][]=['volume'=>$plan,'label'=>$name?:$id,'cost'=>(float)($b['price']??$b['amount']??0)]; } }
        } elseif ($admin) {
            $type=$u['role']==='admin'?'base':'agent';
            foreach(\App\Services\SeasonalPrices::apply(DB::all('SELECT * FROM bundle_prices WHERE owner_id=? AND price_type=? AND is_active=1 ORDER BY network',[$admin,$type]),(int)$admin,$type) as $p) $all[$p['network']][]=['volume'=>$p['volume'],'label'=>$p['volume'],'cost'=>(float)$p['price']];
            foreach($all as &$items) usort($items,static function($a,$b){ preg_match('/[\d.]+/',$a['volume'],$am);preg_match('/[\d.]+/',$b['volume'],$bm);return (float)($am[0]??0)<=>(float)($bm[0]??0); }); unset($items);
        }
        $seasonal=[]; $selected=$req->str('season','christmas');
        if ($u['role']==='admin') {
            if (!in_array($selected,\App\Services\SeasonalPrices::SEASONS,true)) $selected='christmas';
            foreach (DB::all('SELECT s.price_id,s.price FROM seasonal_bundle_prices s JOIN bundle_prices p ON p.id=s.price_id WHERE p.owner_id=? AND s.season=?',[$owner,$selected]) as $row) $seasonal[$row['price_id']]=$row['price'];
        }
        return view('admin/prices',['pageTitle'=>'My Prices','active'=>'prices','prices'=>$prices,'price_types'=>$types,'networks'=>['MTN','AT','TEL'],'cost_prices'=>$costs,'all_bundles'=>$all,'user'=>$u,'seasonal_prices'=>$seasonal,'selected_season'=>$selected,'active_season'=>\App\Services\SeasonalPrices::active()],'layouts/dashboard');
    }
    public function seasonal(Request $req): Response
    {
        $season=$req->str('season');
        if (!in_array($season,\App\Services\SeasonalPrices::SEASONS,true)) return redirect('/prices','error','Choose a valid season.');
        $action=$req->str('action');
        if (!in_array($action,['save','enable','disable'],true)) return redirect('/prices','error','Choose a valid seasonal pricing action.');
        $owner=$this->owner(Auth::user());
        if ($action==='save') {
            if ($req->str('prices_complete') !== '1') return redirect('/prices?season='.$season,'error','The submitted price list was incomplete. No prices were saved.');
            $values=$req->post['seasonal_price'] ?? null;
            if (!is_array($values)) return redirect('/prices?season='.$season,'error','No seasonal prices were submitted.');
            $items=DB::all("SELECT id FROM bundle_prices WHERE owner_id=? AND price_type IN ('agent','api','customer')",[$owner]);
            $allowed=array_fill_keys(array_map(static fn($row)=>(string)$row['id'],$items),true);
            foreach ($values as $id=>$value) {
                if (!isset($allowed[(string)$id]) || !is_string($value) || (trim($value)!=='' && (!preg_match('/^\d{1,9}(?:\.\d{1,2})?$/D',trim($value)) || (float)$value<=0))) return redirect('/prices?season='.$season,'error','Enter valid positive prices with at most two decimal places.');
            }
            DB::transaction(function () use ($values,$season,$req): void {
                foreach ($values as $id=>$value) {
                    $existing=DB::val('SELECT id FROM seasonal_bundle_prices WHERE price_id=? AND season=?',[(int)$id,$season]);
                    if (trim($value)==='') { if ($existing) DB::exec('DELETE FROM seasonal_bundle_prices WHERE id=?',[$existing]); continue; }
                    $data=['price'=>trim($value),'updated_at'=>DB::now()];
                    if ($existing) DB::update('seasonal_bundle_prices',$data,'id=?',[$existing]);
                    else DB::insert('seasonal_bundle_prices',$data+['price_id'=>(int)$id,'season'=>$season]);
                }
                DB::insert('audit_logs',['admin_id'=>Auth::id(),'action'=>'seasonal_prices_saved','target'=>$season,'detail'=>count($values).' prices reviewed','ip_address'=>substr($req->ip(),0,45),'created_at'=>DB::now()]);
            });
        } else {
            DB::transaction(function () use ($action,$season,$req): void {
                Settings::set('seasonal_pricing',$action==='enable' ? $season : 'off');
                DB::insert('audit_logs',['admin_id'=>Auth::id(),'action'=>'seasonal_pricing_'.$action,'target'=>$season,'ip_address'=>substr($req->ip(),0,45),'created_at'=>DB::now()]);
            });
        }
        return redirect('/prices?season='.$season,'completed',$action==='save'?'Seasonal prices saved.':($action==='enable'?'Seasonal prices enabled.':'Regular prices restored.'));
    }
    public function save(Request $req): Response
    {
        $u=Auth::user(); $network=strtoupper($req->str('network'));$volume=$req->str('volume');$raw=$req->str('price','0');$type=$req->str('price_type');
        if (!$this->allowed($u,$type)) return redirect('/prices','error','Not allowed to set this price type');
        if (!is_numeric($raw) || !is_finite((float)$raw)) return redirect('/prices','error','Invalid price');
        $floor=in_array($u['role'],['agent','subagent'],true)&&$type==='customer'?Commission::getCostForUser($u,$network,$volume):null;
        if ($floor && (float)$raw<$floor) return redirect('/prices','error',"❌ Price GH₵$raw is below your cost (GH₵".number_format($floor,2,'.','').'). Set a higher price.');
        $this->store($this->owner($u),$network,$volume,$type,(float)$raw);
        return redirect('/prices','completed',ucfirst($type)." price for $network {$volume}GB set to GH₵$raw");
    }
    public function bulk(Request $req): Response
    {
        $u=Auth::user();$type=$req->str('price_type');if(!$this->allowed($u,$type))return redirect('/prices','error','Not allowed');
        $owner=$this->owner($u);$saved=0;$skipped=0;
        DB::transaction(function() use($req,$u,$type,$owner,&$saved,&$skipped):void {
            foreach($req->post as $key=>$value) {
                if (!str_starts_with((string)$key,'price_') || !is_scalar($value) || trim((string)$value)==='') continue;
                $parts=explode('_',(string)$key,3);if(count($parts)!==3 || !is_numeric($value) || !is_finite((float)$value) || (float)$value<=0)continue;
                [, $net,$volume]=$parts;$floor=in_array($u['role'],['agent','subagent'],true)&&$type==='customer'?Commission::getCostForUser($u,$net,$volume):null;
                if($floor && (float)$value<$floor){$skipped++;continue;} $this->store($owner,$net,$volume,$type,(float)$value);$saved++;
            }
        });
        $message="✅ Saved $saved prices".($skipped?" ($skipped skipped — price below your cost)":''); return redirect('/prices',$saved?'completed':'error',$message);
    }
    public function delete(Request $req): Response
    {
        $u=Auth::user();$id=$req->param('price_id');if(!ctype_digit((string)$id))return Response::text('Not found',404);
        $row=$u['role']==='admin'?DB::one('SELECT id FROM bundle_prices WHERE id=?',[$id]):DB::one('SELECT id FROM bundle_prices WHERE id=? AND owner_id=?',[$id,$u['id']]);
        if(!$row)return Response::text('Not found',404); DB::exec('DELETE FROM bundle_prices WHERE id=?',[$id]);return redirect('/prices','completed','Price removed');
    }
    public function clear(Request $req): Response
    {
        if(!Auth::isAdmin())return redirect('/prices','error','Unauthorized');
        $deleted=DB::transaction(function()use($req):int{$n=DB::exec('DELETE FROM bundle_prices WHERE owner_id=?',[$this->owner(Auth::user())]); DB::insert('audit_logs',['admin_id'=>Auth::id(),'action'=>'clear_all_prices','detail'=>'Deleted '.$n.' prices','ip_address'=>substr($req->ip(),0,45),'created_at'=>DB::now()]);return $n;});
        return redirect('/prices','completed',"✅ Cleared $deleted prices. Now sync from ElsBee to reload.");
    }
    public function syncElsbee(Request $r): Response { return $this->sync('elsbee','ElsBee'); }
    public function syncDatamart(Request $r): Response { return $this->sync('datamart','DataMart'); }
    public function syncDatabosshub(Request $r): Response { return $this->sync('databosshub','DataBossHub'); }
    public function syncBrowndatahub(Request $r): Response { return $this->sync('browndatahub','BrownDataHub'); }
    public function syncDatasika(Request $r): Response { return $this->sync('datasika','DataSika'); }
    private function sync(string $provider,string $label): Response
    {
        if(!Auth::isAdmin())return redirect('/prices','error','Unauthorized');$owner=$this->owner(Auth::user());$fetched=[];$skipped=[];
        foreach(['MTN','AT','TEL'] as $net){try{$res=Provider::getBundles($net,$provider);$bundles=$res['data']['bundles']??[];if(($res['status']??'')!=='success'||!is_array($bundles)||!$bundles){$skipped[]=$net.': '.($res['message']??'No bundles returned');continue;}$fetched[$net]=$bundles;}catch(\Throwable $e){$skipped[]=$net.': '.$e->getMessage();}}
        $synced=DB::transaction(function()use($fetched,$owner,$provider):int{$n=0;foreach($fetched as $net=>$bundles){DB::exec("DELETE FROM bundle_prices WHERE owner_id=? AND network=? AND price_type='base'",[$owner,$net]);if(in_array($provider,['databosshub','browndatahub'],true))Settings::set('network_disabled_'.$net,'0');$seen=[];foreach($bundles as $b){$volume=trim((string)($b['plan_name']??$b['size']??''));$price=$b['price']??0;if($volume===''||!is_numeric($price)||(float)$price<=0||isset($seen[$volume])||($provider==='elsbee'&&ctype_digit($volume)))continue;$seen[$volume]=true;$this->store($owner,$net,$volume,'base',(float)$price);$n++;}}return $n;});
        return redirect('/prices',$synced?'completed':'error',"✅ Synced $synced base prices from $label".($skipped?' (skipped: '.implode(', ',$skipped).')':''));
    }
}
