<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\{Auth,DB,Request,Response};
use App\Services\SeasonalPrices;

final class SeasonalMusicController
{
    public function index(Request $req): Response
    {
        $tracks=DB::all('SELECT * FROM seasonal_music_tracks ORDER BY season,id');
        return view('admin/seasonal_music',['pageTitle'=>'Seasonal music','active'=>'seasonal_music','tracks'=>$tracks],'layouts/dashboard');
    }

    public function upload(Request $req): Response
    {
        $season=$req->str('season'); $title=$req->str('title'); $file=$req->files['track'] ?? null;
        if (!in_array($season,SeasonalPrices::SEASONS,true) || $title==='' || mb_strlen($title)>120 || $req->str('rights')!=='yes') {
            return redirect('/admin/seasonal-music','error','Choose a season, enter a title, and confirm you have permission to host the recording.');
        }
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name']) || ($file['size'] ?? 0)<=0 || $file['size']>20*1024*1024) {
            return redirect('/admin/seasonal-music','error','Upload an MP3 up to 20 MB. Check the server upload limit if the file was rejected.');
        }
        if (!class_exists(\finfo::class)) {
            error_log('Seasonal music upload requires the PHP fileinfo extension.');
            return redirect('/admin/seasonal-music','error','The server needs the PHP fileinfo extension before tracks can be uploaded.');
        }
        $mime=(new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (strtolower(pathinfo((string)($file['name'] ?? ''),PATHINFO_EXTENSION))!=='mp3' || !in_array($mime,['audio/mpeg','audio/mp3','audio/x-mpeg','audio/x-mp3'],true)) {
            return redirect('/admin/seasonal-music','error','The selected file is not a valid MP3.');
        }
        $dir=BASE_PATH.'/public/uploads/seasonal-music';
        if (!is_dir($dir) && !mkdir($dir,0755,true) && !is_dir($dir)) throw new \RuntimeException('Unable to create seasonal music directory.');
        $filename=bin2hex(random_bytes(16)).'.mp3';
        if (!move_uploaded_file($file['tmp_name'],$dir.'/'.$filename)) throw new \RuntimeException('Unable to save seasonal music.');
        try {
            DB::transaction(function () use ($req,$season,$title,$filename): void {
                $id=DB::insert('seasonal_music_tracks',['season'=>$season,'title'=>$title,'filename'=>$filename,'created_at'=>DB::now()]);
                DB::insert('audit_logs',['admin_id'=>Auth::id(),'action'=>'seasonal_music_uploaded','target'=>'track:'.$id,'detail'=>$season,'ip_address'=>substr($req->ip(),0,45),'created_at'=>DB::now()]);
            });
        } catch (\Throwable $e) {
            if (!unlink($dir.'/'.$filename)) error_log('Unable to remove unregistered seasonal music file: '.$filename);
            throw $e;
        }
        return redirect('/admin/seasonal-music','completed','Track uploaded.');
    }

    public function delete(Request $req): Response
    {
        $id=$req->param('id');
        if (!$id || !ctype_digit($id)) return Response::text('Not found',404);
        $track=DB::one('SELECT * FROM seasonal_music_tracks WHERE id=?',[$id]);
        if (!$track || !preg_match('/^[a-f0-9]{32}\.mp3$/D',$track['filename'])) return Response::text('Not found',404);
        $path=BASE_PATH.'/public/uploads/seasonal-music/'.$track['filename'];
        if (is_file($path) && !unlink($path)) throw new \RuntimeException('Unable to remove seasonal music file.');
        DB::transaction(function () use ($req,$id,$track): void {
            DB::exec('DELETE FROM seasonal_music_tracks WHERE id=?',[$id]);
            DB::insert('audit_logs',['admin_id'=>Auth::id(),'action'=>'seasonal_music_deleted','target'=>'track:'.$id,'detail'=>$track['season'],'ip_address'=>substr($req->ip(),0,45),'created_at'=>DB::now()]);
        });
        return redirect('/admin/seasonal-music','completed','Track removed.');
    }
}
