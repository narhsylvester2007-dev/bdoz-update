<h1 class="text-2xl font-bold mb-2">SMM Services</h1>
<p class="text-slate-500 text-sm mb-6">
    Add social media services from your
    <a href="https://yoyomedia.in/api" target="_blank" class="text-blue-500 hover:underline">YoyoMedia panel</a>.
    Customers pay in GHS via Paystack.
</p>

<div class="max-w-3xl space-y-6">

    <!-- Exchange rate + Add service form -->
    <div class="glass-card rounded-2xl p-6">
        <h2 class="font-bold text-slate-700 mb-4">Add / Update Service</h2>
        <form method="POST" class="space-y-4"><?= csrf_field() ?>
            <input type="hidden" name="action" value="save_service">

            <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">YoyoMedia Service ID</label>
                    <input type="text" name="yoyo_id" required placeholder="e.g. 1234"
                        class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Display Name</label>
                    <input type="text" name="name" required placeholder="e.g. Instagram Followers"
                        class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Platform</label>
                    <select name="platform"
                        class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                        <?php foreach ($platforms as $p): ?>
                        <option value="<?= e($p['slug']) ?>"><?= e($p['name']) ?></option>
                        <?php endforeach ?>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Price (GH₵ per 1000)</label>
                    <input type="number" name="price" required step="0.01" min="0" placeholder="0.00"
                        class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Min Qty</label>
                    <input type="number" name="min_qty" value="100" min="1"
                        class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Max Qty</label>
                    <input type="number" name="max_qty" value="10000" min="1"
                        class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>

            <div class="flex items-center gap-3 pt-1">
                <div class="flex items-center gap-2">
                    <label class="text-xs font-semibold text-slate-500">$1 USD =</label>
                    <input type="number" name="usd_to_ghs" value="<?= e($usd_to_ghs) ?>" step="0.01" min="1"
                        class="w-20 px-2 py-1.5 border border-slate-200 rounded-lg text-sm outline-none focus:ring-2 focus:ring-blue-500">
                    <label class="text-xs text-slate-500">GH₵</label>
                </div>
                <button type="submit"
                    onclick="setButtonLoading(this)"
                    class="ml-auto px-6 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold rounded-xl transition-all">
                    Add Service
                </button>
            </div>
        </form>
    </div>

    <!-- Configured services -->
    <?php if ($configured): ?>
    <div class="glass-card rounded-2xl p-6">
        <h2 class="font-bold text-slate-700 mb-4">Active Services (<?= count($configured) ?>)</h2>
        <div class="space-y-2">
            <?php foreach ($configured as $svc): ?>
            <?php $cost_usd=$rate_lookup[$svc['service_id']] ?? 0; ?>
            <?php $cost_ghs=round($cost_usd*$usd_to_ghs,2); ?>
            <?php $margin=$cost_ghs>0 ? $svc['price_ghs']-$cost_ghs : null; ?>
            <div class="flex items-center gap-3 p-3 bg-slate-50 rounded-xl border border-slate-100">
                <div class="flex-1 min-w-0">
                    <p class="font-semibold text-sm text-slate-800"><?= e($svc['name']) ?></p>
                    <div class="flex flex-wrap gap-3 text-xs text-slate-400 mt-0.5">
                        <span>ID: <code class="font-mono text-blue-600"><?= e($svc['service_id']) ?></code></span>
                        <span>Platform: <?= e($svc['platform']) ?></span>
                        <span>Min: <?= e(number_format($svc['min_qty'])) ?> · Max: <?= e(number_format($svc['max_qty'])) ?></span>
                    </div>
                </div>
                <div class="text-right shrink-0">
                    <p class="text-sm font-bold text-slate-700">GH₵<?= e(number_format($svc['price_ghs'],2)) ?>/1k</p>
                    <?php if ($cost_ghs > 0): ?>
                    <p class="text-xs text-slate-400">Cost: GH₵<?= e(number_format($cost_ghs,2)) ?>/1k</p>
                    <?php if ($margin !== null): ?>
                    <p class="text-xs font-bold <?php if ($margin > 0): ?>text-green-600<?php else: ?>text-red-500<?php endif ?>">
                        <?php if ($margin > 0): ?>+<?php endif ?>GH₵<?= e(number_format($margin,2)) ?> margin
                    </p>
                    <?php endif ?>
                    <?php endif ?>
                </div>
                <form method="POST" class="shrink-0"
                      onsubmit="return confirm('Remove service?')"><?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_service">
                    <input type="hidden" name="yoyo_id" value="<?= e($svc['service_id']) ?>">
                    <input type="hidden" name="usd_to_ghs" value="<?= e($usd_to_ghs) ?>">
                    <button type="submit" onclick="setButtonLoading(this)"
                        class="p-1.5 text-red-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-all">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/>
                        </svg>
                    </button>
                </form>
            </div>
            <?php endforeach ?>
        </div>
    </div>
    <?php endif ?>

    <!-- YoyoMedia catalogue -->
    <?php if ($yoyo_services): ?>
    <div class="glass-card rounded-2xl p-6">
        <h2 class="font-bold text-slate-700 mb-1">YoyoMedia Catalogue</h2>
        <p class="text-xs text-slate-400 mb-3">Click a row to pre-fill the form above. Filter by name.</p>
        <input type="text" id="catalogSearch" placeholder="Search services…"
            class="w-full px-3 py-2 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-blue-500 mb-3">
        <div class="bg-white rounded-xl border border-slate-200 overflow-hidden overflow-x-auto max-h-80 overflow-y-auto">
            <table class="w-full text-xs">
                <thead class="bg-slate-50 border-b border-slate-200 sticky top-0">
                    <tr>
                        <th class="text-left px-3 py-2 font-semibold text-slate-600">ID</th>
                        <th class="text-left px-3 py-2 font-semibold text-slate-600">Name</th>
                        <th class="text-left px-3 py-2 font-semibold text-slate-600">Category</th>
                        <th class="text-left px-3 py-2 font-semibold text-slate-600">Rate (USD/1k)</th>
                        <th class="text-left px-3 py-2 font-semibold text-slate-600">Cost (GH₵/1k)</th>
                        <th class="text-left px-3 py-2 font-semibold text-slate-600">Min / Max</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100" id="catalogTable">
                    <?php foreach ($yoyo_services as $s): ?>
                    <?php $sid=$s['services'] ?? $s['service'] ?? $s['id'] ?? ''; ?>
                    <?php $rate=(float)($s['rate'] ?? 0); ?>
                    <?php $cost_ghs=round($rate*$usd_to_ghs,2); ?>
                    <tr class="hover:bg-blue-50 cursor-pointer catalog-row"
                        data-name="<?= e(strtolower((string)($s['name'] ?? ''))) ?>"
                        data-service="<?= e(json_encode([$sid, $s['name'] ?? '', strtolower((string)($s['Category'] ?? $s['category'] ?? '')), $rate, $s['min'] ?? 10, $s['max'] ?? 10000])) ?>" onclick="prefillForm(...JSON.parse(this.dataset.service))">
                        <td class="px-3 py-2 font-mono font-bold text-blue-600"><?= e($sid) ?></td>
                        <td class="px-3 py-2 text-slate-700"><?= e($s['name'] ?? '') ?></td>
                        <td class="px-3 py-2 text-slate-400"><?= e($s['Category'] ?? $s['category'] ?? '—') ?></td>
                        <td class="px-3 py-2">$<?= e($rate) ?></td>
                        <td class="px-3 py-2 font-semibold text-slate-700">GH₵<?= e(number_format($cost_ghs,2)) ?></td>
                        <td class="px-3 py-2 text-slate-400"><?= e($s['min'] ?? '') ?> / <?= e($s['max'] ?? '') ?></td>
                    </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php else: ?>
    <div class="p-4 bg-amber-50 border border-amber-200 rounded-xl text-sm text-amber-700">
        ⚠️ Could not load YoyoMedia catalogue. Make sure <code class="font-mono bg-white px-1 rounded">YOYOMEDIA_API_KEY</code> is set.
    </div>
    <?php endif ?>

    <div class="flex gap-3">
        <a href="/admin/smm-orders"
            class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm font-semibold rounded-xl">
            View All Orders →
        </a>
        <a href="/smm" target="_blank"
            class="px-4 py-2 bg-blue-50 hover:bg-blue-100 text-blue-700 text-sm font-semibold rounded-xl">
            Preview SMM Page →
        </a>
    </div>
</div>

<script>
var USD_TO_GHS = <?= e($usd_to_ghs) ?>;

document.getElementById('catalogSearch')?.addEventListener('input', function() {
    var q = this.value.toLowerCase();
    document.querySelectorAll('.catalog-row').forEach(function(row) {
        row.style.display = row.dataset.name.includes(q) ? '' : 'none';
    });
});

function prefillForm(id, name, category, rate, minQty, maxQty) {
    // Scroll to form
    document.querySelector('form').scrollIntoView({behavior:'smooth', block:'start'});

    // Pre-fill fields
    document.querySelector('[name="yoyo_id"]').value  = id;
    document.querySelector('[name="name"]').value     = name;
    document.querySelector('[name="min_qty"]').value  = minQty;
    document.querySelector('[name="max_qty"]').value  = maxQty;

    // Guess platform from category/name
    var text = (category + ' ' + name).toLowerCase();
    var platformMap = {
        instagram: 'instagram', youtube: 'youtube', tiktok: 'tiktok',
        facebook: 'facebook', twitter: 'twitter', 'x ': 'twitter',
        telegram: 'telegram', snapchat: 'snapchat', spotify: 'spotify',
    };
    var sel = document.querySelector('[name="platform"]');
    for (var kw in platformMap) {
        if (text.includes(kw)) { sel.value = platformMap[kw]; break; }
    }

    // Suggest price: cost * 1.3 (30% margin)
    var costGhs = rate * USD_TO_GHS;
    var suggested = Math.ceil(costGhs * 1.3 * 100) / 100;
    document.querySelector('[name="price"]').value = suggested.toFixed(2);
}
</script>
