<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\{Auth,DB,Env,Request,Response,Session};
use App\Services\Mailer;
final class AdminBroadcastController
{
    public function index(Request $req): Response
    {
        if(!Auth::isAdmin())return redirect('/');
        $agent=(int)DB::val("SELECT COUNT(*) FROM users WHERE role='agent' AND is_active=1 AND is_approved=1");
        $subagent=(int)DB::val("SELECT COUNT(*) FROM users WHERE role='subagent' AND is_active=1 AND is_approved=1");
        $data=['pageTitle'=>'Broadcast Email','active'=>'admin_broadcast','agent_count'=>$agent,'subagent_count'=>$subagent,'preview_users'=>[],'preview_target'=>'','preview_subject'=>'','dry_run'=>false,'broadcast_result'=>Session::pull('admin_broadcast_result')];
        if($req->method==='POST'){
            $subject=$req->str('subject');$body=$req->str('body');$target=$req->str('target','all');$channel=$req->str('channel','email');$dry=$req->str('dry_run')==='1';
            if($subject===''||$body==='')return redirect('/admin/broadcast','error','Subject and message are required');
            if($channel!=='in_app' && (!Env::get('MAIL_USERNAME') || !Env::get('MAIL_PASSWORD')))return redirect('/admin/broadcast','error','❌ Email is not configured on this server. Set MAIL_USERNAME and MAIL_PASSWORD.');
            $where=in_array($target,['agent','subagent'],true)?'role=?':"role IN ('agent','subagent')";$args=in_array($target,['agent','subagent'],true)?[$target]:[];
            $users=DB::all("SELECT id,username,email,role FROM users WHERE $where AND is_active=1 AND is_approved=1",$args);
            if(!$users)return redirect('/admin/broadcast','error','No users found for the selected group');
            if($dry){Session::flash('completed','🔍 Dry run: '.count($users).' user(s) would receive this '.($channel==='in_app'?'notification':'email').'. Target: '.$target.'. No '.($channel==='in_app'?'notifications':'emails').' sent.');$data['dry_run']=true;$data['preview_users']=$users;$data['preview_subject']=$subject;$data['preview_target']=$target;return view('admin/broadcast',$data,'layouts/dashboard');}
            $sent=0;$failed=0;
            foreach($users as $u){
                if($channel==='in_app'){
                    DB::insert('notifications',['user_id'=>$u['id'],'message'=>mb_substr($subject.': '.$body,0,500),'type'=>'info','created_at'=>DB::now()]);$sent++;
                }else{
                    $html='<div style="font-family:sans-serif;max-width:560px;margin:auto;padding:24px"><div style="background:'.e(setting('brand_primary')).';padding:20px 24px;color:white"><h2>'.e(setting('brand_name')).'</h2></div><div style="padding:24px;border:1px solid #e2e8f0"><p style="white-space:pre-line">'.e($body).'</p></div></div>';
                    try{[$ok]=Mailer::send($u['email'],$subject,$html);if($ok)$sent++;else $failed++;}catch(\Throwable){$failed++;}
                }
            }
            DB::insert('audit_logs',['admin_id'=>Auth::id(),'action'=>$channel==='in_app'?'broadcast_notification':'broadcast_email','detail'=>mb_substr('Subject: '.$subject.' | Sent: '.$sent.' | Failed: '.$failed.' | Target: '.$target,0,500),'ip_address'=>substr($req->ip(),0,45),'created_at'=>DB::now()]);
            Session::set('admin_broadcast_result',['sent'=>$sent,'failed'=>$failed,'total'=>count($users),'target'=>$target,'subject'=>$subject]);
            return redirect('/admin/broadcast','completed',$channel==='in_app'?'✅ In-app broadcast sent.':'✅ Email broadcast started. Results will appear below after completion.');
        }
        return view('admin/broadcast',$data,'layouts/dashboard');
    }
}
