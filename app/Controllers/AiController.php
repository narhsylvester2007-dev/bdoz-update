<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Auth, DB, Request, Response, Session, Settings};
use App\Services\AssistantFeedback;

final class AiController
{
    private array $rate = [];

    private function allowed(string $key, int $limit = 10): bool
    {
        $now = time();
        $hits = (array) Session::get('_ai_hits_' . $key, []);
        $hits = array_values(array_filter($hits, static fn($time) => $now - (int) $time < 60));
        if (count($hits) >= $limit) return false;
        $hits[] = $now;
        Session::set('_ai_hits_' . $key, $hits);
        return true;
    }

    public function index(Request $request): Response
    {
        return view('dashboard/ai_chat', ['pageTitle'=>'AI Assistant','active'=>'ai.index'], 'layouts/dashboard');
    }

    public function reset(Request $request): Response
    {
        foreach (['_ai_history','_ai_hits','_ai_hits_feedback'] as $key) Session::forget($key);
        return Response::json(['status'=>'ok']);
    }

    public function verifyNumber(Request $request): Response
    {
        return Response::json(['error'=>'BDOZ AI is read-only. Use the dashboard for number verification.'],403);
    }

    public function feedback(Request $request): Response
    {
        $userId=(int)Auth::id();
        if (!$this->allowed('feedback_'.$userId,10)) return Response::json(['error'=>'Too many requests. Please wait a minute.'],429);
        try {
            AssistantFeedback::save($request->json() ?: $request->post,'user:'.$userId);
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error'=>$e->getMessage()],400);
        } catch (\Throwable $e) {
            return Response::json(['error'=>'Feedback is temporarily unavailable.'],503);
        }
        return Response::json(['status'=>'ok']);
    }

    public function chat(Request $request): Response
    {
        $data=$request->json(); if (!$data) $data=$request->post;
        $message=is_string($data['message'] ?? null)?trim((string)$data['message']):''; $action=is_string($data['action']??null)?strtolower(trim((string)$data['action'])):'';
        if (strlen($message)>2000) return Response::json(['error'=>'Messages must be 2000 characters or fewer.'],400);
        if ($message==='' && $action==='') return Response::json(['error'=>'Message or action is required.'],400);
        if (!in_array($action,['','check_failed_orders','check_pending_orders'],true)) return Response::json(['error'=>'BDOZ AI is read-only and cannot perform that action.'],400);
        $user=Auth::user();
        if (!$this->allowed('ai_'.$user['id'],10)) return Response::json(['error'=>'Too many requests. Please wait a minute.'],429);
        $text=strtolower($message);
        if (preg_match('/[\r\n`{};=]|[\w.+-]+@[\w.-]+\.[a-z]{2}|sk-[a-z0-9_-]{8}|Bearer\s+\S+/i',$message)) return $this->reply('For security, I cannot process scripts, credentials, email addresses or other private text.',true,$message);

        if ($action==='check_failed_orders' || str_contains($text,'failed order') || str_contains($text,'failed orders')) {
            $orders=DB::all("SELECT reference,network,volume,recipient,amount,status,created_at FROM transactions WHERE user_id=? AND sold_by IS NULL AND (price_type IS NULL OR price_type IN ('direct','api','promo')) AND status='failed' ORDER BY created_at DESC LIMIT 5",[$user['id']]);
            if (!$orders) return $this->reply('No failed personal BDOZ orders were found. Customer-link and PMU orders are not included.',true,$message);
            $lines=array_map(static fn($o)=>"{$o['reference']}: {$o['network']} {$o['volume']}, recipient {$o['recipient']}, GH₵".number_format((float)$o['amount'],2).', failed.',$orders);
            return $this->reply("Your latest failed personal BDOZ orders:\n".implode("\n",$lines)."\nCheck your wallet and contact support before trying again.",true,$message);
        }
        if ($action==='check_pending_orders' || (str_contains($text,'order') && preg_match('/pending|processing|active|on hold/',$text))) {
            $orders=DB::all("SELECT reference,network,volume,recipient,amount,status,created_at FROM transactions WHERE user_id=? AND sold_by IS NULL AND status IN ('pending','processing','on_hold') ORDER BY created_at DESC LIMIT 5",[$user['id']]);
            if (!$orders) return $this->reply('No active personal BDOZ orders were found.',true,$message);
            $lines=array_map(static fn($o)=>"{$o['reference']}: {$o['network']} {$o['volume']} -> {$o['recipient']}, {$o['status']}.",$orders);
            return $this->reply("Your active personal BDOZ orders:\n".implode("\n",$lines),true,$message);
        }
        if (preg_match('/balance|wallet|commission|earnings/',$text)) {
            $wallet=DB::one('SELECT balance,commission_balance FROM wallets WHERE user_id=?',[$user['id']]);
            if (!$wallet) return $this->reply('No personal BDOZ wallet was found. Contact support if you expected one.',true,$message);
            return $this->reply('Your personal BDOZ top-up wallet: GH₵'.number_format((float)$wallet['balance'],2)."\nYour commission balance: GH₵".number_format((float)$wallet['commission_balance'],2),true,$message);
        }
        if (preg_match('/withdraw|withdrawal/',$text) && preg_match('/fee|minimum|maximum|limit|how/',$text)) {
            $minimum=(float)Settings::get('withdrawal_min','20'); if($minimum<=0)$minimum=20;
            $maximum=(float)Settings::get('withdrawal_limit','0');
            return $this->reply('Current BDOZ withdrawal minimum: GH₵'.number_format($minimum,2).'; maximum: '.($maximum>0?'GH₵'.number_format($maximum,2):'no configured maximum').'. The fee is 2.5% of the withdrawal amount, charged separately.',true,$message);
        }
        if (preg_match('/my account|my profile|who am i|username|email|role/',$text)) {
            return $this->reply("Your BDOZ account: {$user['username']}\nEmail: {$user['email']}\nRole: {$user['role']}.\nAccount: ".($user['is_active']?'active':'inactive').'; '.($user['is_approved']?'approved':'not approved').'.',true,$message);
        }
        if (preg_match('/(mtn|telecel|vodafone|airteltigo|tigo|tel|\\bat\\b).*?(price|cost|gb)/',$text,$m) || preg_match('/(price|cost).*?(mtn|telecel|vodafone|airteltigo|tigo|tel)/',$text,$m)) {
            $network=str_contains($text,'telecel')||str_contains($text,'vodafone')?'TEL':(str_contains($text,'mtn')?'MTN':'AT');
            $admin=DB::val("SELECT id FROM users WHERE role='admin' ORDER BY id LIMIT 1");
            $prices=$admin?DB::all("SELECT volume,price FROM bundle_prices WHERE owner_id=? AND network=? AND price_type='api' AND is_active=1 ORDER BY price",[$admin,$network]):[];
            $type='api'; if(!$prices) { $type='customer'; $prices=$admin?DB::all("SELECT volume,price FROM bundle_prices WHERE owner_id=? AND network=? AND price_type='customer' AND is_active=1 ORDER BY price",[$admin,$network]):[]; }
            if ($admin) { foreach ($prices as &$price) $price['network']=$network; unset($price); $prices=\App\Services\SeasonalPrices::apply($prices,(int)$admin,$type); }
            if(!$prices) return $this->reply("No active $network bundle prices were found.",true,$message);
            $lines=array_map(static fn($p)=>"{$p['volume']}: GH₵".number_format((float)$p['price'],2),$prices);
            return $this->reply("$network bundle prices:\n".implode("\n",$lines),true,$message);
        }
        $entry=DB::one("SELECT title,content FROM knowledge_base WHERE is_active=1 AND (LOWER(title) LIKE ? OR LOWER(keywords) LIKE ?) ORDER BY id LIMIT 1",['%'.$message.'%','%'.$message.'%']);
        if ($entry) return $this->reply($entry['title']."\n".$entry['content'],true,$message);
        return $this->reply('I do not have enough verified account or knowledge-base information to answer that safely. Please use the dashboard or contact support.',false,$message);
    }

    private function reply(string $answer,bool $unanswered,string $question): Response
    {
        $scope='user:'.Auth::id();
        $token=AssistantFeedback::token($question,$scope,$unanswered);
        return Response::json(['answer'=>$answer,'feedback_token'=>$token]);
    }
}
