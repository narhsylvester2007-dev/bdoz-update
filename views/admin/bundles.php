<h1 class="text-2xl font-bold mb-2">Bundle Status</h1>
<p class="text-slate-500 text-sm mb-6">Control which networks and individual bundles are available for purchase.</p>

<!-- Networks Section -->
<div class="mb-8">
    <h2 class="text-lg font-bold mb-4">Networks</h2>
    <p class="text-slate-500 text-sm mb-4">Disable an entire network to mark it as out of stock. Agents, subagents, and purchase links will see it greyed out.</p>
    <div class="max-w-lg space-y-4">
        <?php foreach (['MTN'=>'MTN','AT'=>'AirtelTigo','TEL'=>'Telecel'] as $net=>$label): ?>
        <?php $disabled = setting('network_disabled_'.$net,'0') === '1'; ?>
        <div class="bg-white border-2 rounded-2xl p-5 flex items-center justify-between transition-all
            <?php if ($disabled): ?>border-red-200 bg-red-50<?php else: ?>border-green-200 bg-green-50<?php endif; ?>">
            <div class="flex items-center space-x-4">
                <span class="w-12 h-12 rounded-xl flex items-center justify-center text-sm font-bold text-white
                    <?php if ($net === 'MTN'): ?>bg-yellow-500
                    <?php elseif ($net === 'AT'): ?>bg-red-500
                    <?php else: ?>bg-purple-500<?php endif; ?>">
                    <?= e($net) ?>
                </span>
                <div>
                    <p class="font-bold text-slate-800"><?= e($label) ?></p>
                    <p class="text-xs mt-0.5 font-semibold
                        <?php if ($disabled): ?>text-red-500<?php else: ?>text-green-600<?php endif; ?>">
                        <?php if ($disabled): ?>🔴 Out of Stock — orders blocked<?php else: ?>🟢 Available — orders allowed<?php endif; ?>
                    </p>
                </div>
            </div>
            <form method="POST" action="/admin/bundle-status/toggle"><?= csrf_field() ?>
                <input type="hidden" name="network" value="<?= e($net) ?>">
                <input type="hidden" name="disabled" value="<?= $disabled ? '0' : '1' ?>">
                <button type="submit" onclick="setButtonLoading(this)"
                    class="px-5 py-2.5 rounded-xl text-sm font-bold transition-all
                    <?php if ($disabled): ?>bg-green-600 hover:bg-green-700 text-white<?php else: ?>bg-red-600 hover:bg-red-700 text-white<?php endif; ?>">
                    <?php if ($disabled): ?>Enable<?php else: ?>Disable<?php endif; ?>
                </button>
            </form>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Bundles Section -->
<?php if ($bundles): ?>
<div class="mb-8">
    <h2 class="text-lg font-bold mb-4">Individual Bundles</h2>
    <p class="text-slate-500 text-sm mb-4">Toggle specific data bundles on or off. Disabled bundles will not appear in purchase options.</p>
    <div class="space-y-2 max-w-2xl">
        <?php foreach (['MTN','AT','TEL'] as $net): ?>
        <?php $net_bundles = array_filter($bundles, static fn($b) => $b['network'] === $net); ?>
        <?php if ($net_bundles): ?>
        <div class="bg-white border border-slate-200 rounded-xl p-4">
            <h3 class="font-bold text-slate-800 mb-3"><?= e($net) ?></h3>
            <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3">
                <?php foreach ($net_bundles as $bundle): ?>
                <form method="POST" action="/admin/bundle-status/toggle" class="inline"><?= csrf_field() ?>
                    <input type="hidden" name="network" value="<?= e($bundle['network']) ?>">
                    <input type="hidden" name="volume" value="<?= e($bundle['volume']) ?>">
                    <input type="hidden" name="disabled" value="<?= $bundle['is_active'] ? '1' : '0' ?>">
                    <button type="submit" onclick="setButtonLoading(this)"
                        class="w-full px-3 py-2 rounded-lg text-sm font-semibold transition-all
                        <?php if ($bundle['is_active']): ?>bg-green-100 text-green-700 hover:bg-green-200
                        <?php else: ?>bg-red-100 text-red-700 hover:bg-red-200<?php endif; ?>">
                        <?php if ($bundle['is_active']): ?>✓<?php else: ?>✕<?php endif; ?> <?= e($bundle['volume']) ?>
                    </button>
                </form>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<div class="mt-6 max-w-lg p-4 bg-slate-50 border border-slate-200 rounded-2xl text-xs text-slate-500 space-y-1">
    <p>⚡ Changes take effect immediately for all new orders.</p>
    <p>🛒 Disabled bundles and networks will not appear in purchase options.</p>
    <p>🔒 Any order attempt for disabled bundles is blocked at the server level.</p>
</div>

