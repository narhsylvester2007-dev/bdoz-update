<h1 class="text-2xl font-bold mb-2">My Prices</h1>
<p class="text-slate-500 text-sm mb-4">
    <?php if ($user['role']==='admin'): ?>Set base costs, agent prices, API and direct customer prices.
    <?php elseif ($user['role']==='agent'): ?>Set prices for your subagents and your public customer link.
    <?php else: ?>Set prices for your public customer purchase link.<?php endif; ?>
</p>

<?php if ($user['role']==='admin'): ?>
<section class="glass-card rounded-2xl p-6 mb-6">
    <h2 class="font-bold text-lg">Seasonal prices</h2>
    <p class="text-sm text-slate-500">Active: <?= e($active_season === 'off' ? 'Regular prices' : ucfirst(str_replace('_',' ',$active_season))) ?>. Blank seasonal prices use the current regular price. Base costs are never changed.</p>
    <form method="get" action="/prices" class="flex flex-wrap gap-3 mt-4">
        <label for="price-season" class="sr-only">Season to edit</label><select id="price-season" name="season" class="p-2">
            <?php foreach (['christmas'=>'Christmas','new_year'=>'New Year','new_month'=>'New Month'] as $value=>$label): ?><option value="<?= e($value) ?>" <?= $selected_season===$value?'selected':'' ?>><?= e($label) ?></option><?php endforeach ?>
        </select><button class="px-4 py-2 rounded-xl border">Choose season</button>
    </form>
    <form method="post" action="/prices/seasonal" class="mt-4 space-y-4"><?= csrf_field() ?><input type="hidden" name="season" value="<?= e($selected_season) ?>">
        <?php foreach (['agent','api','customer'] as $type): ?>
        <div><h3 class="font-bold"><?= e(ucfirst($type)) ?> prices</h3><div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            <?php foreach ($prices[$type] as $p): ?><label class="block text-sm"><?= e($p['network'].' '.$p['volume']) ?> <span class="text-slate-500">(regular GH₵<?= e(number_format((float)$p['price'],2,'.','')) ?>)</span>
                <input class="block w-full p-2" type="number" min="0.01" max="999999999.99" step="0.01" name="seasonal_price[<?= e($p['id']) ?>]" value="<?= isset($seasonal_prices[$p['id']]) ? e(number_format((float)$seasonal_prices[$p['id']],2,'.','')) : '' ?>" placeholder="Use regular">
            </label><?php endforeach ?>
        </div></div>
        <?php endforeach ?>
        <button name="action" value="save" class="px-4 py-2 rounded-xl bg-blue-600 text-white">Save <?= e(str_replace('_',' ',$selected_season)) ?> prices</button>
        <input type="hidden" name="prices_complete" value="1">
    </form>
    <form method="post" action="/prices/seasonal" class="flex flex-wrap gap-3 mt-4"><?= csrf_field() ?><input type="hidden" name="season" value="<?= e($selected_season) ?>">
        <button name="action" value="enable" class="px-4 py-2 rounded-xl bg-blue-600 text-white">Enable <?= e(str_replace('_',' ',$selected_season)) ?> prices</button>
        <button name="action" value="disable" class="px-4 py-2 rounded-xl border">Turn off seasonal prices</button>
    </form>
</section>
<div class="flex items-center gap-3 mb-6 flex-wrap">
    <form method="POST" action="/prices/sync-base"><?= csrf_field() ?>
        <button type="submit" onclick="setButtonLoading(this)" class="inline-flex items-center space-x-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl transition-all">
            <i data-lucide="refresh-cw" class="w-4 h-4"></i>
            <span>Sync from ElsBee</span>
        </button>
    </form>
    <form method="POST" action="/prices/sync-base-datamart"><?= csrf_field() ?>
        <button type="submit" onclick="setButtonLoading(this)" class="inline-flex items-center space-x-2 px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-sm font-semibold rounded-xl transition-all">
            <i data-lucide="refresh-cw" class="w-4 h-4"></i>
            <span>Sync from DataMart</span>
        </button>
    </form>
    <form method="POST" action="/prices/sync-base-databosshub"><?= csrf_field() ?>
        <button type="submit" onclick="setButtonLoading(this)" class="inline-flex items-center space-x-2 px-4 py-2 bg-purple-600 hover:bg-purple-700 text-white text-sm font-semibold rounded-xl transition-all">
            <i data-lucide="refresh-cw" class="w-4 h-4"></i>
            <span>Sync from DataBossHub</span>
        </button>
    </form>
    <form method="POST" action="/prices/sync-base-browndatahub"><?= csrf_field() ?>
        <button type="submit" onclick="setButtonLoading(this)" class="inline-flex items-center space-x-2 px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold rounded-xl transition-all">
            <i data-lucide="refresh-cw" class="w-4 h-4"></i>
            <span>Sync from BrownDataHub</span>
        </button>
    </form>
    <form method="POST" action="/prices/sync-base-datasika"><?= csrf_field() ?>
        <button type="submit" onclick="setButtonLoading(this)" class="inline-flex items-center space-x-2 px-4 py-2 bg-cyan-600 hover:bg-cyan-700 text-white text-sm font-semibold rounded-xl transition-all">
            <i data-lucide="refresh-cw" class="w-4 h-4"></i>
            <span>Sync from DataSika</span>
        </button>
    </form>
        <form method="POST" action="/prices/clear-all"
              onsubmit="if(confirm('Delete ALL saved prices? This cannot be undone.')){setButtonLoading(this);return true;}return false;"><?= csrf_field() ?>
            <button type="submit" class="inline-flex items-center space-x-2 px-4 py-2 bg-red-50 hover:bg-red-100 text-red-600 text-sm font-semibold rounded-xl border border-red-200 transition-all">
            <i data-lucide="trash-2" class="w-4 h-4"></i>
            <span>Clear All Prices</span>
        </button>
    </form>
    <span class="text-xs text-slate-400">Sync base prices from your active provider, then set agent/customer markups</span>
</div>
<?php endif; ?>

<?php if ($cost_prices && $user['role']!=='admin'): ?>
<div class="mb-6 p-4 bg-blue-50 border border-blue-200 rounded-2xl">
    <p class="text-sm font-semibold text-blue-800 mb-3">📊 Your Cost Prices (what you pay per bundle)</p>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-2">
        <?php foreach ($cost_prices as $key=>$cost): ?>
        <?php $parts=explode('_',$key,2); ?>
        <div class="bg-white rounded-xl px-3 py-2 border border-blue-100 text-center">
            <p class="text-xs font-bold text-slate-600"><?= e($parts[0]) ?> <?= e($parts[1] ?? '') ?></p>
            <p class="text-sm font-bold text-blue-600">GH₵<?= e(number_format((float)$cost,2,'.','')) ?></p>
        </div>
        <?php endforeach; ?>
    </div>
    <p class="text-xs text-blue-600 mt-2">Set your selling price higher than the cost price to make profit.</p>
</div>
<?php endif; ?>

<!-- Bulk Price Entry Tabs -->
<div class="glass-card rounded-2xl p-6">
    <!-- Price Type Tabs -->
    <div class="flex space-x-2 mb-6 border-b border-slate-200 pb-4 overflow-x-auto">
        <?php foreach ($price_types as $index=>$pt): ?>
        <button onclick="showTab('<?= e($pt) ?>')" id="tab-<?= e($pt) ?>"
            class="tab-btn px-4 py-2 text-sm font-semibold rounded-xl transition-all whitespace-nowrap
            <?php if ($index===0): ?>bg-blue-600 text-white<?php else: ?>bg-slate-100 text-slate-600 hover:bg-slate-200<?php endif; ?>">
            <?= e(ucfirst($pt)) ?>
            <?php if ($pt==='base'): ?><span class="text-[10px] ml-1 opacity-70">(cost)</span>
            <?php elseif ($pt==='agent'): ?><span class="text-[10px] ml-1 opacity-70">(agents pay)</span>
            <?php elseif ($pt==='api'): ?><span class="text-[10px] ml-1 opacity-70">(developers)</span>
            <?php elseif ($pt==='subagent'): ?><span class="text-[10px] ml-1 opacity-70">(subagents pay)</span>
            <?php elseif ($pt==='customer'): ?><span class="text-[10px] ml-1 opacity-70">(public link)</span>
            <?php endif; ?>
        </button>
        <?php endforeach; ?>
    </div>

    <?php foreach ($price_types as $index=>$pt): ?>
    <div id="tabcontent-<?= e($pt) ?>" class="tab-content <?php if ($index!==0): ?>hidden<?php endif; ?>">
        <form method="POST" action="/prices/save-bulk"><?= csrf_field() ?>
            <input type="hidden" name="price_type" value="<?= e($pt) ?>">

            <?php foreach ($networks as $network): ?>
            <?php if (!empty($all_bundles[$network])): ?>
            <div class="mb-6">
                <h3 class="font-bold text-slate-700 mb-3 flex items-center space-x-2">
                    <span class="w-8 h-8 rounded-lg flex items-center justify-center text-xs font-bold text-white
                        <?php if ($network==='MTN'): ?>bg-yellow-500
                        <?php elseif ($network==='AT'): ?>bg-red-500
                        <?php else: ?>bg-purple-500<?php endif; ?>">
                        <?= e($network) ?>
                    </span>
                    <span><?= e($network==='MTN' ? 'MTN' : ($network==='AT' ? 'AirtelTigo' : 'Telecel')) ?></span>
                </h3>
                <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3">
                    <?php foreach ($all_bundles[$network] as $bundle): ?>
                    <?php $existing=null; foreach ($prices[$pt] as $item) { if ($item['network']===$network && $item['volume']===$bundle['volume']) { $existing=$item; break; } } ?>
                    <div class="border border-slate-200 rounded-xl p-3 hover:border-blue-300 transition-all">
                        <div class="flex items-center justify-between mb-2">
                            <span class="font-bold text-sm text-slate-800"><?= e($bundle['volume']) ?></span>
                            <?php if ($bundle['cost']>0): ?>
                            <span class="text-[10px] text-slate-400">Cost: GH₵<?= e(number_format((float)$bundle['cost'],2,'.','')) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="relative">
                            <span class="absolute left-2 top-1/2 -translate-y-1/2 text-slate-400 text-xs">GH₵</span>
                            <input type="number" name="price_<?= e($network) ?>_<?= e($bundle['volume']) ?>"
                                step="0.01" min="0.01"
                                value="<?= $existing ? e(number_format((float)$existing['price'],2,'.','')) : '' ?>"
                                placeholder="0.00"
                                class="w-full pl-8 pr-2 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
            <?php endforeach; ?>

            <div class="flex items-center justify-between pt-4 border-t border-slate-100">
                <p class="text-xs text-slate-400">Leave blank to skip. Only filled prices will be saved.</p>
                <button type="submit" onclick="setButtonLoading(this)" class="glass-btn ripple px-6 py-3 text-white font-bold rounded-xl">
                    Save All <?= e(ucfirst($pt)) ?> Prices
                </button>
            </div>
        </form>

        <!-- Existing prices summary -->
        <?php if ($prices[$pt]): ?>
        <div class="mt-6 border-t border-slate-100 pt-4">
            <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-3">Saved <?= e(ucfirst($pt)) ?> Prices</p>
            <div class="flex flex-wrap gap-2">
                <?php $current_net=''; ?>
                <?php foreach ($prices[$pt] as $p): ?>
                <?php if ($p['network']!==$current_net): ?>
                <?php $current_net=$p['network']; ?>
                <div class="w-full text-xs font-bold text-slate-400 mt-2"><?= e($p['network']) ?></div>
                <?php endif; ?>
                <div class="flex items-center space-x-1 bg-slate-50 border border-slate-200 rounded-lg px-2 py-1">
                    <span class="text-xs font-semibold text-slate-700"><?= e($p['volume']) ?></span>
                    <span class="text-xs text-green-600 font-bold">GH₵<?= e(number_format((float)$p['price'],2,'.','')) ?></span>
                    <form method="POST" action="/prices/delete/<?= e($p['id']) ?>" class="inline"><?= csrf_field() ?>
                        <button type="submit" onclick="setButtonLoading(this)" class="text-red-400 hover:text-red-600 ml-1 text-xs">×</button>
                    </form>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>

<?php if (in_array($user['role'],['agent','subagent'],true)): ?>
<div class="mt-6 glass-card rounded-2xl p-5 max-w-sm">
    <h2 class="font-bold text-sm mb-3">💰 Price Calculator</h2>
    <p class="text-xs text-slate-400 mb-3">See your margin before setting a customer price.</p>
    <div class="space-y-3">
        <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">Your Cost (GH₵)</label>
            <input type="number" id="calcCost" step="0.01" placeholder="e.g. 4.90" oninput="calcMargin()"
                class="glass-input w-full px-3 py-2 rounded-xl text-sm transition-all">
        </div>
        <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">Your Customer Price (GH₵)</label>
            <input type="number" id="calcPrice" step="0.01" placeholder="e.g. 5.50" oninput="calcMargin()"
                class="glass-input w-full px-3 py-2 rounded-xl text-sm transition-all">
        </div>
        <p id="calcResult" class="text-sm font-bold text-slate-400 mt-2">Enter values above</p>
    </div>
</div>
<?php endif; ?>




<script>
function calcMargin() {
    var cost = parseFloat(document.getElementById('calcCost').value) || 0;
    var price = parseFloat(document.getElementById('calcPrice').value) || 0;
    var margin = price - cost;
    var pct = cost > 0 ? ((margin / cost) * 100).toFixed(1) : 0;
    document.getElementById('calcResult').textContent =
        margin >= 0
        ? 'Margin: GH₵' + margin.toFixed(2) + ' (' + pct + '%)'
        : 'Price is below cost!';
    document.getElementById('calcResult').className =
        margin >= 0 ? 'text-sm font-bold text-green-600 mt-2' : 'text-sm font-bold text-red-500 mt-2';
}
function showTab(pt) {
    document.querySelectorAll('.tab-content').forEach(el => el.classList.add('hidden'));
    document.querySelectorAll('.tab-btn').forEach(el => {
        el.classList.remove('bg-blue-600', 'text-white');
        el.classList.add('bg-slate-100', 'text-slate-600');
    });
    document.getElementById('tabcontent-' + pt).classList.remove('hidden');
    var btn = document.getElementById('tab-' + pt);
    btn.classList.add('bg-blue-600', 'text-white');
    btn.classList.remove('bg-slate-100', 'text-slate-600');
}
</script>

