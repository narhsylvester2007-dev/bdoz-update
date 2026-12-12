<?php
$musicTracks = in_array($seasonal_theme, ['christmas','new_month','new_year'], true)
    ? \App\Core\DB::all('SELECT title,filename FROM seasonal_music_tracks WHERE season=? ORDER BY id',[$seasonal_theme])
    : [];
if ($musicTracks):
?>
<style>
.seasonal-player{position:fixed;left:16px;bottom:80px;z-index:9000}.seasonal-player-toggle{width:52px;height:52px;border:1px solid #bfd8c9;border-radius:12px;background:#124b3e;color:#f6d891;font-size:23px;cursor:pointer}.seasonal-player-toggle:focus-visible{outline:3px solid #eabb70;outline-offset:3px}.seasonal-player-panel{position:absolute;left:0;bottom:60px;width:min(360px,calc(100vw - 32px));padding:16px;background:#fff;color:#0f172a;border-radius:12px;box-shadow:0 6px 24px #0004}.seasonal-player-panel[hidden]{display:none}.seasonal-player-panel audio{display:block;width:100%;margin:12px 0}.seasonal-player-list{max-height:180px;overflow:auto;list-style:none;padding:0;margin:0}.seasonal-player-list button{display:block;width:100%;padding:8px;text-align:left;border:0;border-radius:6px;background:transparent;color:#0f172a;cursor:pointer}.seasonal-player-list button[aria-current=true]{background:#e5f4ed;font-weight:bold}.seasonal-player-error{font-size:12px;color:#b91c1c}
</style>
<div class="seasonal-player">
  <button type="button" class="seasonal-player-toggle" aria-label="Open seasonal playlist" aria-expanded="false" aria-controls="seasonal-player-panel">♫</button>
  <div class="seasonal-player-panel" id="seasonal-player-panel" hidden>
    <strong><?= e(ucwords(str_replace('_',' ',$seasonal_theme))) ?> playlist</strong>
    <audio controls preload="none" aria-label="Seasonal music player"></audio>
    <p class="seasonal-player-error" role="status"></p>
    <ol class="seasonal-player-list">
      <?php foreach($musicTracks as $i=>$track): ?><li><button type="button" data-track="<?= e($i) ?>" aria-current="<?= $i===0?'true':'false' ?>"><?= e($track['title']) ?></button></li><?php endforeach ?>
    </ol>
  </div>
</div>
<script>
(()=>{const root=document.querySelector('.seasonal-player'),toggle=root.querySelector('.seasonal-player-toggle'),panel=root.querySelector('.seasonal-player-panel'),audio=root.querySelector('audio'),error=root.querySelector('.seasonal-player-error'),buttons=[...root.querySelectorAll('[data-track]')],tracks=<?= json_encode(array_map(static fn($track)=>'/uploads/seasonal-music/'.$track['filename'],$musicTracks),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;let index=0;function select(i,play){index=i;audio.src=tracks[index];buttons.forEach((button,n)=>button.setAttribute('aria-current',String(n===index)));error.textContent='';if(play)audio.play().catch(()=>{error.textContent='Unable to play this track. Try another track.'})}toggle.addEventListener('click',()=>{const open=panel.hidden;panel.hidden=!open;toggle.setAttribute('aria-expanded',String(open));toggle.setAttribute('aria-label',open?'Close seasonal playlist':'Open seasonal playlist');if(open&&!audio.getAttribute('src'))select(0,false);if(!open)audio.pause()});buttons.forEach((button,i)=>button.addEventListener('click',()=>select(i,true)));audio.addEventListener('ended',()=>select((index+1)%tracks.length,true));audio.addEventListener('error',()=>{error.textContent='Unable to play this track. Try another track.'})})();
</script>
<?php endif ?>
