<?php if (in_array($seasonal_theme, ['christmas','new_month','new_year'], true)):
$tracks = [
    'christmas'=>['yXQViqx6GMY','Mariah Carey - All I Want For Christmas Is You'],
    'new_year'=>['3Uo0JAUWijM','ABBA - Happy New Year'],
    'new_month'=>['3GwjfUFyY6M','Kool & The Gang - Celebration'],
];
[$video, $title] = $tracks[$seasonal_theme];
?>
<style>
.seasonal-player{position:fixed;left:16px;bottom:80px;z-index:9000}.seasonal-player-toggle{width:52px;height:52px;border:1px solid #bfd8c9;border-radius:12px;background:#124b3e;color:#f6d891;font-size:23px;cursor:pointer}.seasonal-player-toggle:focus-visible{outline:3px solid #eabb70;outline-offset:3px}.seasonal-player-panel{position:absolute;left:0;bottom:60px;width:min(360px,calc(100vw - 32px));padding:12px;background:#fff;color:#0f172a;border-radius:12px;box-shadow:0 6px 24px #0004}.seasonal-player-panel[hidden]{display:none}.seasonal-player-panel iframe{display:block;width:100%;height:203px;border:0;margin-top:8px}.seasonal-player-panel a{font-size:12px;color:#1d4ed8;text-decoration:underline}
</style>
<div class="seasonal-player">
  <button type="button" class="seasonal-player-toggle" aria-label="Open seasonal music" aria-expanded="false" aria-controls="seasonal-player-panel">♫</button>
  <div class="seasonal-player-panel" id="seasonal-player-panel" hidden>
    <strong><?= e($title) ?></strong>
    <p>Press play in the official YouTube player.</p>
    <div class="seasonal-player-content"></div>
    <a href="https://www.youtube.com/watch?v=<?= e($video) ?>" target="_blank" rel="noopener noreferrer">Watch on YouTube if playback is unavailable</a>
  </div>
</div>
<script>
(()=>{const root=document.querySelector('.seasonal-player'),button=root.querySelector('button'),panel=root.querySelector('.seasonal-player-panel'),content=root.querySelector('.seasonal-player-content');button.addEventListener('click',()=>{const open=panel.hidden;panel.hidden=!open;button.setAttribute('aria-expanded',String(open));button.setAttribute('aria-label',open?'Close seasonal music':'Open seasonal music');if(open){const player=document.createElement('iframe');player.title=<?= json_encode($title,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;player.src='https://www.youtube-nocookie.com/embed/<?= e($video) ?>';player.allow='encrypted-media; picture-in-picture';player.allowFullscreen=true;player.referrerPolicy='strict-origin-when-cross-origin';content.appendChild(player)}else content.replaceChildren()})})();
</script>
<?php endif ?>
