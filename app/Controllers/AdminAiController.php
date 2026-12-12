<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\{Auth,DB,Request,Response,Session};
use App\Services\AssistantFeedback;
final class AdminAiController
{
    public function index(Request $request): Response
    {
        if(!Auth::isAdmin()) return redirect('/dashboard');
        AssistantFeedback::purgeExpired();
        $entries=DB::all('SELECT * FROM knowledge_base ORDER BY category,title');
        $counts=DB::all("SELECT rating,COUNT(*) AS count FROM assistant_feedback GROUP BY rating");
        $unanswered=(int)DB::val('SELECT COUNT(*) FROM assistant_feedback WHERE unanswered=1');
        $questions=DB::all("SELECT question,COUNT(*) AS count FROM assistant_feedback WHERE question IS NOT NULL GROUP BY question ORDER BY count DESC LIMIT 20");
        return view('dashboard/admin_ai_knowledge',['pageTitle'=>'AI Knowledge','active'=>'ai.admin','entries'=>$entries,'categories'=>['faq','order','withdrawal','api','guide','general'],'feedback_counts'=>array_column($counts,'count','rating'),'unanswered_count'=>$unanswered,'shared_questions'=>$questions]);
    }
    public function create(Request $request): Response
    {
        if(!Auth::isAdmin()) return redirect('/dashboard');
        $title=$request->str('title');$content=$request->str('content');$category=strtolower($request->str('category','general'));
        if($title===''||$content===''){Session::flash('error','Title and content are required.');return redirect('/admin/ai-knowledge');}
        DB::insert('knowledge_base',['category'=>$category,'title'=>$title,'content'=>$content,'keywords'=>$request->str('keywords'),'is_active'=>1,'created_at'=>DB::now(),'updated_at'=>DB::now()]);
        return redirect('/admin/ai-knowledge','completed','Knowledge base entry created.');
    }
    public function edit(Request $request): Response
    {
        if(!Auth::isAdmin()) return redirect('/dashboard');
        $id=(int)$request->param('entry_id');$entry=DB::one('SELECT id FROM knowledge_base WHERE id=?',[$id]);if(!$entry)return redirect('/admin/ai-knowledge');
        $active = !empty($request->post['is_active']) ? 1 : 0;
        DB::update('knowledge_base',['category'=>strtolower($request->str('category','general')),'title'=>$request->str('title'),'content'=>$request->str('content'),'keywords'=>$request->str('keywords'),'is_active'=>$active,'updated_at'=>DB::now()],'id=?',[$id]);
        return redirect('/admin/ai-knowledge','completed','Knowledge base entry updated.');
    }
    public function delete(Request $request): Response
    {
        if(!Auth::isAdmin()) return redirect('/dashboard');
        DB::exec('DELETE FROM knowledge_base WHERE id=?',[(int)$request->param('entry_id')]);
        return redirect('/admin/ai-knowledge','completed','Knowledge base entry deleted.');
    }
}
