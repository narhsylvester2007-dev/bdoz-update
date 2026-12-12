<?php
declare(strict_types=1);
define('BASE_PATH', dirname(__DIR__));
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = BASE_PATH . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) require $file;
    }
});
require BASE_PATH . '/app/helpers.php';
use App\Core\DB;
use App\Services\MomoReminders;
use App\Services\SmsBroadcast;
function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$now = DB::now();
$uid = DB::insert('users', ['username'=>'sms_test', 'email'=>'sms-test@example.test', 'password_hash'=>'x', 'created_at'=>$now]);
$broadcast = DB::insert('sms_broadcasts', ['admin_id'=>$uid, 'target'=>'all', 'provider'=>'arkesel', 'message'=>'hello', 'created_at'=>$now]);
foreach (['0240000001', '0240000002', '0240000003'] as $phone) DB::insert('sms_broadcast_recipients', ['broadcast_id'=>$broadcast, 'phone'=>$phone]);
DB::exec("UPDATE sms_broadcast_recipients SET status='sending', started_at=? WHERE phone=?", [gmdate('Y-m-d H:i:s', time()-181), '0240000003']);
$sent = [];
SmsBroadcast::$sender = function ($phone, $message, $provider) use (&$sent) { $sent[] = $phone; return ['status' => count($sent) === 1 ? 'success' : 'error']; };
SmsBroadcast::process(); SmsBroadcast::process();
check(count($sent) === 2, 'Only pending recipients should be sent once');
$statuses = array_column(DB::all('SELECT status FROM sms_broadcast_recipients ORDER BY id'), 'status');
check($statuses === ['sent','unknown','unknown'], 'Results and stale sending must be recorded safely');
$reminders = [];
MomoReminders::$sender = function ($phone, $message) use (&$reminders) { $reminders[] = [$phone, $message]; return ['status'=>'success']; };
$add = function ($number, $status, $created) use ($uid): int { return DB::insert('transactions', ['user_id'=>$uid, 'reference'=>'test'.$number, 'network'=>'MTN', 'volume'=>'1GB', 'recipient'=>'0241234567', 'amount'=>1, 'status'=>$status, 'created_at'=>$created, 'updated_at'=>$created]); };
$a=$add(1,'awaiting_payment',$now); $b=$add(2,'awaiting_payment',$now); $c=$add(3,'awaiting_payment',$now); $old=$add(4,'awaiting_payment',gmdate('Y-m-d H:i:s',time()-1900)); $paid=$add(5,'completed',$now);
MomoReminders::record('transaction',$old,'0241234567'); MomoReminders::record('transaction',$paid,'0241234567'); MomoReminders::record('transaction',$a,'0201234567');
check((int)DB::val('SELECT COUNT(*) FROM momo_reminder_orders') === 0, 'Old, completed and non-MTN orders are ignored');
MomoReminders::record('transaction',$a,'233241234567'); MomoReminders::record('transaction',$a,'0241234567');
check(count($reminders) === 0, 'One unique order must not trigger reminder');
MomoReminders::record('transaction',$b,'0241234567'); MomoReminders::record('transaction',$c,'0241234567');
check(count($reminders) === 1 && $reminders[0][0] === '0241234567', 'Second order triggers one normalized reminder and cooldown prevents repeats');
check(str_contains($reminders[0][1], 'Never share your PIN'), 'Safety message is present');
putenv('SECRET_KEY=local-test-key');
$token = \App\Services\AssistantFeedback::token('How does this work?', 'user:1', true);
try { \App\Services\AssistantFeedback::save(['rating'=>'helpful','share_question'=>false,'token'=>$token], 'user:2'); throw new RuntimeException('Scope accepted'); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), 'session'), 'Scope mismatch'); }
try { \App\Services\AssistantFeedback::save(['rating'=>'helpful','share_question'=>false,'token'=>$token.'x'], 'user:1'); throw new RuntimeException('Invalid signature accepted'); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), 'invalid'), 'Invalid signature'); }
\App\Services\AssistantFeedback::save(['rating'=>'helpful','share_question'=>false,'token'=>$token], 'user:1');
$feedback = DB::one('SELECT * FROM assistant_feedback');
check($feedback['question'] === null && (int)$feedback['unanswered'] === 1, 'Privacy opt-out and unanswered flag');
try { \App\Services\AssistantFeedback::save(['rating'=>'helpful','share_question'=>false,'token'=>$token], 'user:1'); throw new RuntimeException('Duplicate accepted'); } catch (InvalidArgumentException $e) { check(str_contains($e->getMessage(), 'already'), 'Duplicate token'); }
$token = \App\Services\AssistantFeedback::token('Shared question', 'user:1', false);
\App\Services\AssistantFeedback::save(['rating'=>'unhelpful','share_question'=>true,'token'=>$token], 'user:1');
check(DB::val("SELECT question FROM assistant_feedback WHERE rating = 'unhelpful'") === 'Shared question', 'Explicit question sharing');
DB::exec("UPDATE assistant_feedback SET created_at = ? WHERE rating = 'helpful'", [gmdate('Y-m-d H:i:s', time()-31*86400)]);
check(\App\Services\AssistantFeedback::purgeExpired() === 1, 'Feedback retention cleanup');
echo "SMS, MoMo and feedback service tests passed\n";
