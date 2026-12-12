<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\{Auth, DB, Request, Response};
use App\Services\{Paystack, SmsBroadcast};

final class AdminToolsController
{
    public function storefrontPreview(Request $req): Response
    {
        $page=$req->str('page','home');
        if (!in_array($page,['home','track'],true)) return Response::text('Preview not found',404);
        $shop=['id'=>0,'name'=>'Sample Data Shop','primary_color'=>'#0ea5e9','accent_color'=>'#0f1117','background_color'=>'#0f1117','theme_style'=>'dark','landing_design'=>'aurora','logo_data'=>null,'logo_mime'=>null,'status'=>'active','tagline'=>'Your data, delivered','landing_title'=>'Stay connected. Choose your plan.','landing_subtitle'=>'Sample Data Shop makes buying data bundles simple.','description'=>'','contact_email'=>'','whatsapp_number'=>''];
        $data=['storefront'=>$shop,'preview'=>true];
        if ($page==='track') return view('storefront/track',$data+['reference'=>'','error'=>null,'order'=>null,'delivery_events'=>[]],null);
        return view('storefront/home',$data+['owner_purchase_url'=>'#','is_owner'=>false,'advertisements'=>[]],null);
    }

    public function applications(Request $req): Response
    {
        if ($req->method === 'POST') {
            $id = $req->int('application_id');
            $decision = $req->str('decision');
            $reason = $req->str('reason');
            if ($id < 1 || !in_array($decision, ['approve', 'reject', 'activate', 'suspend', 'resume'], true)) {
                return redirect('/admin/storefront-applications', 'error', 'Choose a valid application and action.');
            }
            if ($decision === 'reject' && ($reason === '' || mb_strlen($reason) > 500)) {
                return redirect('/admin/storefront-applications', 'error', 'Provide a rejection reason of at most 500 characters.');
            }
            if (in_array($decision, ['activate', 'suspend', 'resume'], true) && $req->str('confirmed') !== 'yes') {
                return redirect('/admin/storefront-applications', 'error', 'Confirm the storefront action before continuing.');
            }
            try {
                DB::transaction(function () use ($id, $decision, $reason, $req): void {
                    $lock = DB::driver() === 'mysql' ? ' FOR UPDATE' : '';
                    $app = DB::one('SELECT * FROM storefront_applications WHERE id=?' . $lock, [$id]);
                    if (!$app) throw new \InvalidArgumentException('Application not found.');
                    $now = DB::now();
                    if (in_array($decision, ['approve', 'reject'], true)) {
                        if ($app['status'] !== 'pending') throw new \InvalidArgumentException('Only pending applications can be reviewed.');
                        if ($decision === 'approve') {
                            $conflict = DB::one('SELECT id FROM storefronts WHERE owner_id=? OR subdomain=? OR (custom_domain IS NOT NULL AND custom_domain=?)', [$app['owner_id'], $app['requested_subdomain'], $app['custom_domain']]);
                            if ($conflict) throw new \InvalidArgumentException('The owner or domain is already assigned to a storefront.');
                            DB::insert('storefronts', ['application_id'=>$id, 'owner_id'=>$app['owner_id'], 'name'=>$app['shop_name'], 'subdomain'=>$app['requested_subdomain'], 'custom_domain'=>$app['custom_domain'], 'payment_mode'=>'bdoz', 'description'=>$app['business_description'], 'custom_domain_status'=>$app['custom_domain'] ? 'pending' : 'not_configured', 'status'=>'pending_setup', 'created_at'=>$now]);
                        }
                        DB::update('storefront_applications', ['status'=>$decision === 'approve' ? 'approved' : 'rejected', 'review_reason'=>$decision === 'reject' ? $reason : null, 'reviewed_by'=>Auth::id(), 'reviewed_at'=>$now, 'updated_at'=>$now], 'id=?', [$id]);
                        $message = $decision === 'approve' ? 'Your storefront application was approved. Activation follows DNS and HTTPS checks.' : 'Your storefront application was rejected: ' . mb_substr($reason, 0, 400);
                    } else {
                        $shop = DB::one('SELECT * FROM storefronts WHERE application_id=?' . $lock, [$id]);
                        $expected = ['activate'=>'pending_setup', 'suspend'=>'active', 'resume'=>'suspended'][$decision];
                        if ($app['status'] !== 'approved' || !$shop || $shop['status'] !== $expected) throw new \InvalidArgumentException('The storefront status changed or this action is not available.');
                        $values = ['status'=>$decision === 'suspend' ? 'suspended' : 'active'];
                        if ($decision === 'activate') $values['custom_domain_status'] = $shop['custom_domain'] ? 'verified' : 'not_configured';
                        DB::update('storefronts', $values, 'id=?', [$shop['id']]);
                        $message = 'Your storefront was ' . ['activate'=>'activated', 'suspend'=>'suspended', 'resume'=>'resumed'][$decision] . '.';
                    }
                    DB::insert('notifications', ['user_id'=>$app['owner_id'], 'message'=>$message, 'type'=>$decision === 'reject' || $decision === 'suspend' ? 'error' : 'success', 'created_at'=>$now]);
                    DB::insert('audit_logs', ['admin_id'=>Auth::id(), 'action'=>'storefront_' . $decision, 'target'=>'application:' . $id, 'detail'=>$decision === 'reject' ? $reason : $app['requested_subdomain'], 'ip_address'=>substr($req->ip(),0,45), 'created_at'=>$now]);
                });
            } catch (\InvalidArgumentException $e) {
                return redirect('/admin/storefront-applications', 'error', $e->getMessage());
            }
            return redirect('/admin/storefront-applications', 'completed', 'Storefront action saved.');
        }
        $page=max(1,min(100000,$req->int('page',1)));
        $offset=($page-1)*50;
        $applications = DB::all("SELECT a.*, u.username, s.status AS shop_status FROM storefront_applications a JOIN users u ON u.id=a.owner_id LEFT JOIN storefronts s ON s.application_id=a.id ORDER BY CASE WHEN a.status='pending' THEN 0 ELSE 1 END, a.created_at DESC, a.id DESC LIMIT 51 OFFSET ".$offset);
        $hasNext=count($applications)>50;
        if ($hasNext) array_pop($applications);
        return view('admin/storefront_applications', ['pageTitle'=>'Storefront Applications', 'active'=>'storefront.admin_applications', 'applications'=>$applications, 'page'=>$page, 'has_next'=>$hasNext], 'layouts/dashboard');
    }

    public function orderHealth(Request $req): Response
    {
        $counts = [];
        foreach (["SELECT status, COUNT(*) AS total FROM transactions WHERE network <> 'TOPUP' GROUP BY status", 'SELECT status, COUNT(*) AS total FROM storefront_orders GROUP BY status'] as $query) {
            foreach (DB::all($query) as $row) $counts[$row['status']] = ($counts[$row['status']] ?? 0) + (int)$row['total'];
        }
        $search = mb_substr($req->str('q'), 0, 100);
        $results = [];
        if ($search !== '') {
            $pattern = '%' . strtolower($search) . '%';
            foreach (['transaction'=>"SELECT reference,recipient,network,volume,status,provider,created_at FROM transactions WHERE network <> 'TOPUP' AND (LOWER(reference) LIKE ? OR LOWER(recipient) LIKE ?) ORDER BY created_at DESC LIMIT 25", 'storefront'=>'SELECT reference,recipient,network,volume,status,provider,created_at FROM storefront_orders WHERE LOWER(reference) LIKE ? OR LOWER(recipient) LIKE ? ORDER BY created_at DESC LIMIT 25'] as $kind=>$query) {
                foreach (DB::all($query, [$pattern, $pattern]) as $row) { $row['kind']=$kind; $results[]=$row; }
            }
            usort($results, static fn($a,$b)=>strcmp($b['created_at'],$a['created_at']));
        }
        return view('admin/order_health', ['pageTitle'=>'Order Health & Lookup', 'active'=>'dashboard.admin_order_health', 'counts'=>$counts, 'search'=>$search, 'results'=>$results], 'layouts/dashboard');
    }

    public function sms(Request $req): Response
    {
        $ready = SmsBroadcast::tablesAvailable();
        $preview = [];
        if ($req->method === 'POST') {
            $target=$req->str('target'); $provider=$req->str('provider'); $message=$req->str('message');
            if (!in_array($target, ['all','agent','subagent'], true) || !in_array($provider, ['arkesel','wigal','mnotify'], true) || $message === '' || mb_strlen($message) > 1000) {
                return redirect('/admin/broadcast-sms', 'error', 'Choose a valid group and provider, and enter a message of at most 1000 characters.');
            }
            $where = $target === 'all' ? "role IN ('agent','subagent')" : 'role=?';
            $users = DB::all("SELECT username,phone,role FROM users WHERE $where AND is_active=1 AND is_approved=1 AND phone IS NOT NULL AND phone<>''", $target === 'all' ? [] : [$target]);
            $phones = [];
            foreach ($users as $user) {
                if (!preg_match('/^\+?[0-9 ()-]+$/D', $user['phone'])) continue;
                $phone = Paystack::normalizeLocalPhone($user['phone']);
                if (!preg_match('/^0[0-9]{9}$/D', $phone)) continue;
                $phones[$phone] = ['phone'=>$phone, 'username'=>$user['username'], 'role'=>$user['role']];
            }
            if (!$phones) return redirect('/admin/broadcast-sms', 'error', 'No valid recipient numbers were found for that group.');
            if ($req->str('action') === 'preview') {
                $preview = array_values($phones);
            } elseif ($req->str('action') === 'send') {
                if (!$ready) return redirect('/admin/broadcast-sms', 'error', 'SMS queue tables are unavailable. Run the database repair.');
                DB::transaction(function () use ($target, $provider, $message, $phones, $req): void {
                    $id=DB::insert('sms_broadcasts', ['admin_id'=>Auth::id(), 'target'=>$target, 'provider'=>$provider, 'message'=>$message, 'created_at'=>DB::now()]);
                    foreach ($phones as $phone=>$recipient) DB::insert('sms_broadcast_recipients', ['broadcast_id'=>$id, 'phone'=>$phone, 'status'=>'pending']);
                    DB::insert('audit_logs', ['admin_id'=>Auth::id(), 'action'=>'broadcast_sms', 'target'=>'sms_broadcast:'.$id, 'detail'=>count($phones).' recipients; provider: '.$provider, 'ip_address'=>substr($req->ip(),0,45), 'created_at'=>DB::now()]);
                });
                return redirect('/admin/broadcast-sms', 'completed', 'Broadcast queued; delivery requires the order polling worker to run.');
            } else return redirect('/admin/broadcast-sms', 'error', 'Choose preview or queue.');
        }
        $broadcasts = $ready ? DB::all("SELECT b.id,b.target,b.provider,b.created_at,COUNT(r.id) AS total,SUM(CASE WHEN r.status='pending' THEN 1 ELSE 0 END) AS pending,SUM(CASE WHEN r.status='sending' THEN 1 ELSE 0 END) AS sending,SUM(CASE WHEN r.status='sent' THEN 1 ELSE 0 END) AS sent,SUM(CASE WHEN r.status='unknown' THEN 1 ELSE 0 END) AS unknown,SUM(CASE WHEN r.status='cancelled' THEN 1 ELSE 0 END) AS cancelled FROM sms_broadcasts b LEFT JOIN sms_broadcast_recipients r ON r.broadcast_id=b.id GROUP BY b.id,b.target,b.provider,b.created_at ORDER BY b.id DESC LIMIT 20") : [];
        return view('admin/broadcast_sms', ['pageTitle'=>'Broadcast SMS', 'active'=>'dashboard.admin_broadcast_sms', 'queue_ready'=>$ready, 'broadcasts'=>$broadcasts, 'preview'=>$preview, 'form'=>$req->post], 'layouts/dashboard');
    }

    public function cancelSms(Request $req): Response
    {
        $id = $req->param('broadcast_id');
        if ($id === null || !ctype_digit($id) || (int)$id < 1 || !SmsBroadcast::tablesAvailable()) {
            return redirect('/admin/broadcast-sms', 'error', 'Broadcast or queue is unavailable.');
        }
        $cancelled = DB::transaction(function () use ($id, $req): int {
            $count = DB::exec("UPDATE sms_broadcast_recipients SET status='cancelled', finished_at=? WHERE broadcast_id=? AND status='pending'", [DB::now(), (int)$id]);
            if ($count) DB::insert('audit_logs', ['admin_id'=>Auth::id(), 'action'=>'cancel_broadcast_sms', 'target'=>'sms_broadcast:'.$id, 'detail'=>'Cancelled '.$count.' pending recipients', 'ip_address'=>substr($req->ip(),0,45), 'created_at'=>DB::now()]);
            return $count;
        });
        return redirect('/admin/broadcast-sms', $cancelled ? 'completed' : 'error', $cancelled ? "Cancelled $cancelled pending messages. Messages already sending cannot be recalled." : 'No pending messages were found.');
    }
}
