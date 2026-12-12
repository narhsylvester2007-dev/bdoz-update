<h1 class="text-2xl font-bold mb-2">Subscription Prices</h1>
<p class="text-slate-500 text-sm mb-6">Set the GHS price shown on the public subscriptions page. Leave blank to hide the price (shows "Contact us").</p>

<div class="max-w-lg">
    <form method="POST" class="glass-card rounded-2xl p-6 space-y-4">
        <?= csrf_field() ?>
        <?php foreach ($services as $svc): ?>
        <div class="flex items-center gap-4">
            <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0"
                 style="background: <?= e($svc['bg']) ?>;">
                <span class="text-sm font-bold" style="color: <?= e($svc['text_color']) ?>;"><?= e($svc['name'][0]) ?></span>
            </div>
            <div class="flex-1">
                <label class="block text-sm font-semibold text-slate-700"><?= e($svc['name']) ?></label>
                <p class="text-xs text-slate-400"><?= e($svc['tagline']) ?></p>
            </div>
            <div class="flex items-center gap-1 shrink-0">
                <span class="text-sm text-slate-500">GH₵</span>
                <input type="number" name="price_<?= e($svc['slug']) ?>"
                    value="<?= e($svc['price'] ?: '') ?>"
                    step="0.01" min="0" placeholder="—"
                    class="w-24 px-3 py-2 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-blue-500 text-right">
            </div>
        </div>
        <?php endforeach ?>

        <div class="pt-2 border-t border-slate-100">
            <button type="submit" onclick="setButtonLoading(this)"
                class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 rounded-xl transition-all">
                Save Prices
            </button>
        </div>
    </form>

    <div class="mt-4 flex gap-3">
        <a href="/subscriptions" target="_blank"
            class="px-4 py-2 bg-blue-50 hover:bg-blue-100 text-blue-700 text-sm font-semibold rounded-xl transition-all">
            Preview Subscriptions Page →
        </a>
    </div>
</div>
