<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\{App,Auth,DB,Env,Request,Response,Session};

final class SupportController
{
    private function ticket(Request $r, bool $admin = false): ?array
    {
        $id = $r->param('ticket_id', '');
        if (!ctype_digit($id)) return null;
        $sql = 'SELECT t.*, u.username, u.email FROM support_tickets t JOIN users u ON u.id=t.user_id WHERE t.id=?';
        $args = [(int)$id];
        if (!$admin) { $sql .= ' AND t.user_id=?'; $args[] = Auth::id(); }
        return DB::one($sql, $args);
    }
    private function replies(int $id): array
    {
        return DB::all('SELECT r.*, u.username, u.role FROM ticket_replies r JOIN users u ON u.id=r.sender_id WHERE r.ticket_id=? ORDER BY r.created_at ASC, r.id ASC', [$id]);
    }
    private function listing(?int $uid = null, int $limit = 0): array
    {
        $sql = 'SELECT t.*, u.username, (SELECT COUNT(*) FROM ticket_replies r WHERE r.ticket_id=t.id) AS reply_count FROM support_tickets t JOIN users u ON u.id=t.user_id';
        $args = [];
        if ($uid !== null) { $sql .= ' WHERE t.user_id=?'; $args[] = $uid; }
        $sql .= ' ORDER BY t.updated_at DESC, t.id DESC';
        if ($limit) $sql .= ' LIMIT '.(int)$limit;
        return DB::all($sql, $args);
    }
    private function notify(string $to, string $subject, string $html): void
    {
        if (!$to || !class_exists(\App\Services\Mailer::class) || !is_callable([\App\Services\Mailer::class, 'send'])) return;
        try { \App\Services\Mailer::send($to, $subject, $html); } catch (\Throwable $e) { error_log('Support email error: '.$e->getMessage()); }
    }
    private function notifyAdmin(string $subject, string $message, int $id, bool $reply = false): void
    {
        $user = Auth::user();
        $base = rtrim((string)Env::get('APP_URL', ''), '/');
        $html = '<h2>'.($reply ? 'New Reply on Ticket #'.$id : 'New Support Ticket').'</h2><p>'.e($user['username']).' ('.e($user['email']).')</p><p>'.nl2br(e($message)).'</p><a href="'.e($base.'/admin/support/'.$id).'">View &amp; Reply →</a>';
        $this->notify((string)Env::get('MAIL_USERNAME', ''), ($reply ? '💬 Ticket Reply — ' : '🎫 New Support Ticket — ').$subject, $html);
    }
    private function create(string $subject, string $message): int
    {
        return DB::transaction(function () use ($subject, $message) {
            $now = DB::now();
            $id = DB::insert('support_tickets', ['user_id'=>Auth::id(), 'subject'=>$subject, 'status'=>'open', 'created_at'=>$now, 'updated_at'=>$now]);
            DB::insert('ticket_replies', ['ticket_id'=>$id, 'sender_id'=>Auth::id(), 'message'=>$message, 'created_at'=>$now]);
            return $id;
        });
    }
    private function addReply(array $ticket, string $message, string $status): array
    {
        return DB::transaction(function () use ($ticket, $message, $status) {
            $now = DB::now();
            $id = DB::insert('ticket_replies', ['ticket_id'=>$ticket['id'], 'sender_id'=>Auth::id(), 'message'=>$message, 'created_at'=>$now]);
            DB::update('support_tickets', ['status'=>$status, 'updated_at'=>$now], 'id=?', [$ticket['id']]);
            return ['id'=>$id, 'message'=>$message, 'is_mine'=>true, 'created_at'=>gmdate('d M H:i', strtotime($now.' UTC'))];
        });
    }
    public function index(Request $r): Response
    {
        return view('dashboard/support', ['pageTitle'=>'Support', 'active'=>'support.index', 'tickets'=>$this->listing(Auth::id())], 'layouts/dashboard');
    }
    public function createForm(Request $r): Response
    {
        $subject=$r->str('subject'); $message=$r->str('message');
        if ($subject === '' || $message === '') return redirect('/support','error','Subject and message are required.');
        $id=$this->create($subject,$message); $this->notifyAdmin($subject,$message,$id);
        return redirect('/support/'.$id,'completed',"✅ Support ticket submitted. We'll get back to you shortly.");
    }
    public function show(Request $r): Response
    {
        $ticket=$this->ticket($r); if (!$ticket) return App::notFound($r);
        return view('dashboard/support_ticket', ['pageTitle'=>'Ticket #'.$ticket['id'], 'active'=>'support.index', 'ticket'=>$ticket, 'replies'=>$this->replies((int)$ticket['id'])], 'layouts/dashboard');
    }
    public function reply(Request $r): Response
    {
        $ticket=$this->ticket($r); if (!$ticket) return App::notFound($r);
        $message=$r->str('message'); $url='/support/'.$ticket['id'];
        if ($message === '') return redirect($url,'error','Message cannot be empty.');
        $this->addReply($ticket,$message,'open'); $this->notifyAdmin($ticket['subject'],$message,(int)$ticket['id'],true);
        return redirect($url,'completed','✅ Reply sent.');
    }
    public function adminIndex(Request $r): Response
    {
        if (!Auth::isAdmin()) return redirect('/dashboard');
        Session::set('visited_support',gmdate('c'));
        return view('dashboard/admin_support', ['pageTitle'=>'Support Tickets','active'=>'support.admin_tickets','tickets'=>$this->listing()], 'layouts/dashboard');
    }
    public function adminShow(Request $r): Response
    {
        if (!Auth::isAdmin()) return redirect('/dashboard');
        $ticket=$this->ticket($r,true); if (!$ticket) return App::notFound($r);
        return view('dashboard/admin_support_ticket', ['pageTitle'=>'Ticket #'.$ticket['id'],'active'=>'support.admin_tickets','ticket'=>$ticket,'replies'=>$this->replies((int)$ticket['id'])], 'layouts/dashboard');
    }
    public function adminReply(Request $r): Response
    {
        if (!Auth::isAdmin()) return redirect('/dashboard');
        $ticket=$this->ticket($r,true); if (!$ticket) return App::notFound($r);
        $message=$r->str('message'); $url='/admin/support/'.$ticket['id'];
        if ($message === '') return redirect($url,'error','Message cannot be empty.');
        $status=$r->str('status',(string)$ticket['status']); $this->addReply($ticket,$message,$status);
        $base=rtrim((string)Env::get('APP_URL',''),'/');
        $this->notify($ticket['email'],'💬 Reply on your ticket — '.$ticket['subject'],'<h2>💬 Support Reply</h2><p>Hi '.e($ticket['username']).', the support team replied to your ticket:</p><p>'.nl2br(e($message)).'</p><p>Ticket status: '.e($status).'</p><a href="'.e($base.'/support/'.$ticket['id']).'">View Ticket →</a>');
        try { DB::insert('notifications', ['user_id'=>$ticket['user_id'],'message'=>'💬 Support reply on: '.$ticket['subject'],'type'=>'info','link'=>'/support/'.$ticket['id'],'created_at'=>DB::now()]); } catch (\Throwable $e) { error_log('Support notification error: '.$e->getMessage()); }
        return redirect($url,'completed','✅ Reply sent to agent.');
    }
    public function widgetList(Request $r): Response
    {
        $out=[]; foreach ($this->listing(Auth::id(),20) as $t) {
            $last=DB::one('SELECT sender_id,created_at FROM ticket_replies WHERE ticket_id=? ORDER BY created_at DESC,id DESC LIMIT 1',[$t['id']]);
            $out[]=['id'=>(int)$t['id'],'subject'=>$t['subject'],'status'=>$t['status'],'updated_at'=>gmdate('d M Y H:i',strtotime($t['updated_at'].' UTC')),'reply_count'=>(int)$t['reply_count'],'last_reply_at'=>$last ? gmdate('Y-m-d\TH:i:s',strtotime($last['created_at'].' UTC')) : null,'has_support_reply'=>$last ? (int)$last['sender_id'] !== Auth::id() : false];
        } return Response::json($out);
    }
    public function widgetDetail(Request $r): Response
    {
        $t=$this->ticket($r); if (!$t) return App::notFound($r);
        $replies=array_map(fn($v)=>['id'=>(int)$v['id'],'message'=>$v['message'],'is_mine'=>(int)$v['sender_id']===Auth::id(),'created_at'=>gmdate('d M H:i',strtotime($v['created_at'].' UTC'))],$this->replies((int)$t['id']));
        return Response::json(['id'=>(int)$t['id'],'subject'=>$t['subject'],'status'=>$t['status'],'replies'=>$replies]);
    }
    public function widgetCreate(Request $r): Response
    {
        $subject=$r->str('subject'); $message=$r->str('message');
        if ($subject === '' || $message === '') return Response::json(['error'=>'Subject and message are required.'],400);
        $id=$this->create($subject,$message); $this->notifyAdmin($subject,$message,$id);
        return Response::json(['id'=>$id,'subject'=>$subject,'status'=>'open'],201);
    }
    public function widgetReply(Request $r): Response
    {
        $t=$this->ticket($r); if (!$t) return App::notFound($r); $message=$r->str('message');
        if ($message === '') return Response::json(['error'=>'Message cannot be empty.'],400);
        if ($t['status']==='resolved') return Response::json(['error'=>'This ticket is already resolved.'],400);
        $reply=$this->addReply($t,$message,'open'); $this->notifyAdmin($t['subject'],$message,(int)$t['id'],true);
        return Response::json($reply,201);
    }
    public function guestContact(Request $r): Response
    {
        $name=$r->str('name'); $email=$r->str('email'); $message=$r->str('message');
        if ($name === '' || $email === '' || $message === '') return Response::json(['error'=>'All fields are required.'],400);
        if (!str_contains($email,'@') || !str_contains($email,'.')) return Response::json(['error'=>'Please enter a valid email address.'],400);
        $this->notify((string)Env::get('MAIL_USERNAME',''),'💬 Guest Contact — '.$name,'<h2>💬 Guest Contact Form</h2><p>'.e($name).' ('.e($email).') sent a message:</p><p>'.nl2br(e($message)).'</p>');
        return Response::json(['success'=>true,'message'=>"Message sent! We'll get back to you shortly."]);
    }
    public function adminDetail(Request $r): Response
    {
        if (!Auth::isAdmin()) return Response::json(['error'=>'Unauthorized'],403);
        $t=$this->ticket($r,true); if (!$t) return App::notFound($r);
        $replies=array_map(fn($v)=>['id'=>(int)$v['id'],'message'=>$v['message'],'is_admin'=>$v['role']==='admin','sender'=>$v['username'],'created_at'=>gmdate('d M H:i',strtotime($v['created_at'].' UTC'))],$this->replies((int)$t['id']));
        return Response::json(['id'=>(int)$t['id'],'subject'=>$t['subject'],'status'=>$t['status'],'replies'=>$replies]);
    }
}
