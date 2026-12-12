<div class="space-y-6">
    <div><h1 class="text-2xl font-bold">Seasonal music</h1><p class="text-sm text-slate-500">Add at least five MP3 tracks to each season. Playlists follow the visual season and start only when a visitor chooses to play.</p></div>
    <?php if (!class_exists(\finfo::class)): ?><p class="rounded-xl p-4 bg-red-50 text-red-700" role="alert">Uploads are unavailable until PHP's fileinfo extension is enabled on the server.</p><?php endif ?>
    <form method="post" enctype="multipart/form-data" action="/admin/seasonal-music" class="glass-card rounded-2xl p-6 space-y-4">
        <?= csrf_field() ?>
        <label class="block text-sm font-semibold">Season
            <select name="season" required class="glass-input block w-full p-3 mt-1"><option value="christmas">Christmas</option><option value="new_year">New Year</option><option value="new_month">New Month</option></select>
        </label>
        <label class="block text-sm font-semibold">Track title
            <input name="title" maxlength="120" required class="glass-input block w-full p-3 mt-1" placeholder="Artist — song title">
        </label>
        <label class="block text-sm font-semibold">MP3 file (up to 20 MB)
            <input type="file" name="track" accept=".mp3,audio/mpeg" required class="block w-full mt-2">
        </label>
        <p class="text-xs text-slate-500">Server limits: upload <?= e(ini_get('upload_max_filesize')) ?>; request <?= e(ini_get('post_max_size')) ?>. Both must accommodate your file.</p>
        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="rights" value="yes" required><span>I have permission to upload and publicly play this recording.</span></label>
        <button class="glass-btn px-5 py-3 rounded-xl text-white font-bold">Upload track</button>
    </form>
    <?php foreach (['christmas'=>'Christmas','new_year'=>'New Year','new_month'=>'New Month'] as $season=>$label): $items=array_values(array_filter($tracks,static fn($track)=>$track['season']===$season)); ?>
    <section class="glass-card rounded-2xl p-6">
        <h2 class="font-bold text-lg"><?= e($label) ?> <span class="text-sm text-slate-500">(<?= count($items) ?> tracks)</span></h2>
        <?php if (!$items): ?><p class="text-sm text-slate-500 mt-3">No tracks uploaded yet.</p><?php endif ?>
        <?php foreach ($items as $track): ?>
        <div class="flex items-center justify-between gap-4 py-3 border-b"><span><?= e($track['title']) ?></span><form method="post" action="/admin/seasonal-music/<?= e($track['id']) ?>/delete" onsubmit="return confirm('Remove this track?')"><?= csrf_field() ?><button class="text-red-600 font-semibold">Remove</button></form></div>
        <?php endforeach ?>
    </section>
    <?php endforeach ?>
</div>
