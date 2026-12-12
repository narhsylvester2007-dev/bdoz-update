<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\{DB,Settings};
final class OrderPoller
{
    public static function run(int $batchSize=8,float $pause=0.5): array
    {
        $handle=fopen(BASE_PATH.'/storage/poll_orders.lock','c');
        if (!$handle || !flock($handle, LOCK_EX|LOCK_NB)) { if ($handle) fclose($handle); return ['skipped'=>true,'reason'=>'already_running','checked'=>0,'updated'=>[],'errors'=>[]]; }
        try {
            $total=(int)DB::val("SELECT COUNT(*) FROM transactions WHERE status IN ('pending','processing','on_hold') AND network != 'TOPUP' AND datawax_order IS NOT NULL AND datawax_order != ''");
            $updated=[]; $errors=[]; $batch=[];
            if ($total) {
                $cursor=(int)Settings::get('poll_cursor','0'); if ($cursor >= $total || $cursor < 0) $cursor=0;
                $batchSize=max(1,min(100,$batchSize));
                $batch=DB::all("SELECT * FROM transactions WHERE status IN ('pending','processing','on_hold') AND network != 'TOPUP' AND datawax_order IS NOT NULL AND datawax_order != '' ORDER BY id ASC LIMIT $batchSize OFFSET $cursor");
                if (count($batch)<$batchSize && $cursor) {
                    $extra=max(0,$batchSize-count($batch));
                    if ($extra) foreach (DB::all("SELECT * FROM transactions WHERE status IN ('pending','processing','on_hold') AND network != 'TOPUP' AND datawax_order IS NOT NULL AND datawax_order != '' ORDER BY id ASC LIMIT $extra") as $row) {
                        if (!in_array($row['id'],array_column($batch,'id'),true)) $batch[]=$row;
                    }
                }
                Settings::set('poll_cursor',(string)(($cursor+count($batch))%$total));
            }
            foreach ($batch as $i=>$tx) {
                if ($i && $pause>0) usleep((int)($pause*1000000));
                try {
                    $ref=$tx['datawax_order'] ?: $tx['reference']; $provider=$tx['provider'] ?: (str_starts_with($ref,'GN-') ? 'datamart' : 'elsbee');
                    $result=Provider::getOrderStatus($ref,$provider);
                    if (($result['status'] ?? '')!=='success') { $errors[]=['ref'=>$tx['reference'],'provider'=>$provider,'stored_ref'=>$ref,'error'=>$result['message'] ?? '']; continue; }
                    $status=(string)($result['data']['status'] ?? '');
                    if (OrderStatus::apply((int)$tx['id'],$status,$provider)) $updated[]=['ref'=>$tx['reference'],'new'=>OrderStatus::normalize($status),'provider'=>$provider];
                } catch (\Throwable $e) { $errors[]=['ref'=>$tx['reference'],'error'=>$e->getMessage()]; }
            }
            $smm=null;
            if (class_exists(Smm::class)) {
                try {
                    $smm=Smm::pollBatch();
                    foreach ($smm['errors'] ?? [] as $error) $errors[]=is_array($error) ? $error : ['provider'=>'smm','error'=>(string)$error];
                }
                catch (\Throwable $e) { $errors[]=['provider'=>'smm','error'=>$e->getMessage()]; }
            }
            if (class_exists(SmsBroadcast::class)) {
                try { SmsBroadcast::process(); }
                catch (\Throwable $e) { $errors[]=['provider'=>'sms-broadcast','error'=>$e->getMessage()]; }
            }
            $result=['checked'=>count($batch),'updated'=>$updated,'errors'=>$errors];
            if ($smm !== null) $result['smm']=$smm;
            return $result;
        } finally { flock($handle,LOCK_UN); fclose($handle); }
    }
}
