<h1 class="text-2xl font-bold mb-2">Provider Settings</h1>
<p class="text-slate-500 text-sm mb-6">Choose which data provider handles orders for each network.</p>

<div class="max-w-5xl">
    <form method="post" class="glass-card rounded-2xl p-6 space-y-5"><?= csrf_field() ?>
        <?php foreach (['MTN'=>'MTN','AT'=>'AirtelTigo','TEL'=>'Telecel'] as $net=>$label): ?>
        <div>
            <label class="block text-sm font-semibold text-slate-700 mb-3"><?= e($label) ?></label>
            <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-3">
                <label class="flex items-center space-x-3 p-3 border-2 rounded-xl cursor-pointer transition-all bg-white min-h-[80px]
                    <?php if (setting('provider_'.$net, 'elsbee') === 'elsbee'): ?>border-blue-500 bg-blue-50<?php else: ?>border-slate-200 hover:border-slate-300<?php endif; ?>">
                    <input type="radio" name="provider_<?= e($net) ?>" value="elsbee"
                        <?php if (setting('provider_'.$net, 'elsbee') === 'elsbee'): ?>checked<?php endif; ?>
                        class="accent-blue-600 h-4 w-4">
                    <div>
                        <p class="text-sm font-bold text-slate-800">ElsBee</p>
                        <p class="text-xs text-slate-500">elsbeedata.site</p>
                    </div>
                </label>
                <label class="flex items-center space-x-3 p-3 border-2 rounded-xl cursor-pointer transition-all bg-white min-h-[80px]
                    <?php if (setting('provider_'.$net, 'elsbee') === 'datamart'): ?>border-green-500 bg-green-50<?php else: ?>border-slate-200 hover:border-slate-300<?php endif; ?>">
                    <input type="radio" name="provider_<?= e($net) ?>" value="datamart"
                        <?php if (setting('provider_'.$net, 'elsbee') === 'datamart'): ?>checked<?php endif; ?>
                        class="accent-green-600 h-4 w-4">
                    <div>
                        <p class="text-sm font-bold text-slate-800">DataMart</p>
                        <p class="text-xs text-slate-500">datamartgh.shop</p>
                    </div>
                </label>
                <label class="flex items-center space-x-3 p-3 border-2 rounded-xl cursor-pointer transition-all bg-white min-h-[80px]
                    <?php if (setting('provider_'.$net, 'elsbee') === 'databosshub'): ?>border-purple-500 bg-purple-50<?php else: ?>border-slate-200 hover:border-slate-300<?php endif; ?>">
                    <input type="radio" name="provider_<?= e($net) ?>" value="databosshub"
                        <?php if (setting('provider_'.$net, 'elsbee') === 'databosshub'): ?>checked<?php endif; ?>
                        class="accent-purple-600 h-4 w-4">
                    <div>
                        <p class="text-sm font-bold text-slate-800">DataBossHub</p>
                        <p class="text-xs text-slate-500">databosshub.org</p>
                    </div>
                </label>
                <label class="flex items-center space-x-3 p-3 border-2 rounded-xl cursor-pointer transition-all bg-white min-h-[80px]
                    <?php if (setting('provider_'.$net, 'elsbee') === 'browndatahub'): ?>border-amber-500 bg-amber-50<?php else: ?>border-slate-200 hover:border-slate-300<?php endif; ?>">
                    <input type="radio" name="provider_<?= e($net) ?>" value="browndatahub"
                        <?php if (setting('provider_'.$net, 'elsbee') === 'browndatahub'): ?>checked<?php endif; ?>
                        class="accent-amber-600 h-4 w-4">
                    <div>
                        <p class="text-sm font-bold text-slate-800">BrownDataHub</p>
                        <p class="text-xs text-slate-500">browndatahub.com</p>
                    </div>
                </label>
                <label class="flex items-center space-x-3 p-3 border-2 rounded-xl cursor-pointer transition-all bg-white min-h-[80px]
                    <?php if (setting('provider_'.$net, 'elsbee') === 'datasika'): ?>border-cyan-500 bg-cyan-50<?php else: ?>border-slate-200 hover:border-slate-300<?php endif; ?>">
                    <input type="radio" name="provider_<?= e($net) ?>" value="datasika"
                        <?php if (setting('provider_'.$net, 'elsbee') === 'datasika'): ?>checked<?php endif; ?>
                        class="accent-cyan-600 h-4 w-4">
                    <div>
                        <p class="text-sm font-bold text-slate-800">DataSika</p>
                        <p class="text-xs text-slate-500">Developer API v2</p>
                    </div>
                </label>
            </div>
        </div>
        <?php endforeach; ?>

        <div class="pt-2 border-t border-slate-100">
            <label class="block text-sm font-semibold text-slate-700 mb-1">SMS Provider — Delivery</label>
            <p class="text-xs text-slate-400 mb-3">Sent to recipient when data is delivered</p>
            <div class="flex space-x-3">
                <label class="flex-1 flex items-center space-x-3 p-3 border-2 rounded-xl cursor-pointer transition-all
                    <?php if (setting('sms_provider_delivery', 'arkesel') === 'arkesel'): ?>border-purple-500 bg-purple-50<?php else: ?>border-slate-200 hover:border-slate-300<?php endif; ?>">
                    <input type="radio" name="sms_provider_delivery" value="arkesel"
                        <?php if (setting('sms_provider_delivery', 'arkesel') === 'arkesel'): ?>checked<?php endif; ?>
                        class="accent-purple-600">
                    <div>
                        <p class="text-sm font-semibold text-slate-800">Arkesel</p>
                        <p class="text-xs text-slate-400">sms.arkesel.com</p>
                    </div>
                </label>
                <label class="flex-1 flex items-center space-x-3 p-3 border-2 rounded-xl cursor-pointer transition-all
                    <?php if (setting('sms_provider_delivery', 'arkesel') === 'wigal'): ?>border-orange-500 bg-orange-50<?php else: ?>border-slate-200 hover:border-slate-300<?php endif; ?>">
                    <input type="radio" name="sms_provider_delivery" value="wigal"
                        <?php if (setting('sms_provider_delivery', 'arkesel') === 'wigal'): ?>checked<?php endif; ?>
                        class="accent-orange-600">
                    <div>
                        <p class="text-sm font-semibold text-slate-800">Wigal (FROG)</p>
                        <p class="text-xs text-slate-400">frogapi.wigal.com.gh</p>
                    </div>
                </label>
            </div>
        </div>

        <div class="pt-2 border-t border-slate-100">
            <label class="block text-sm font-semibold text-slate-700 mb-1">SMS Provider — Top Up</label>
            <p class="text-xs text-slate-400 mb-3">Sent to user when wallet is topped up</p>
            <div class="flex space-x-3">
                <label class="flex-1 flex items-center space-x-3 p-3 border-2 rounded-xl cursor-pointer transition-all
                    <?php if (setting('sms_provider_topup', 'arkesel') === 'arkesel'): ?>border-purple-500 bg-purple-50<?php else: ?>border-slate-200 hover:border-slate-300<?php endif; ?>">
                    <input type="radio" name="sms_provider_topup" value="arkesel"
                        <?php if (setting('sms_provider_topup', 'arkesel') === 'arkesel'): ?>checked<?php endif; ?>
                        class="accent-purple-600">
                    <div>
                        <p class="text-sm font-semibold text-slate-800">Arkesel</p>
                        <p class="text-xs text-slate-400">sms.arkesel.com</p>
                    </div>
                </label>
                <label class="flex-1 flex items-center space-x-3 p-3 border-2 rounded-xl cursor-pointer transition-all
                    <?php if (setting('sms_provider_topup', 'arkesel') === 'wigal'): ?>border-orange-500 bg-orange-50<?php else: ?>border-slate-200 hover:border-slate-300<?php endif; ?>">
                    <input type="radio" name="sms_provider_topup" value="wigal"
                        <?php if (setting('sms_provider_topup', 'arkesel') === 'wigal'): ?>checked<?php endif; ?>
                        class="accent-orange-600">
                    <div>
                        <p class="text-sm font-semibold text-slate-800">Wigal (FROG)</p>
                        <p class="text-xs text-slate-400">frogapi.wigal.com.gh</p>
                    </div>
                </label>
            </div>
        </div>

        <div class="pt-2 border-t border-slate-100">
            <label class="block text-sm font-semibold text-slate-700 mb-1">Payment Provider</label>
            <p class="text-xs text-slate-400 mb-3">Select which payment provider to use for top-ups and purchases</p>
            <div class="flex space-x-3">
                <label class="flex-1 flex items-center space-x-3 p-3 border-2 rounded-xl cursor-pointer transition-all
                    <?php if (setting('payment_provider', 'paystack') === 'paystack'): ?>border-blue-500 bg-blue-50<?php else: ?>border-slate-200 hover:border-slate-300<?php endif; ?>">
                    <input type="radio" name="payment_provider" value="paystack"
                        <?php if (setting('payment_provider', 'paystack') === 'paystack'): ?>checked<?php endif; ?>
                        class="accent-blue-600">
                    <div>
                        <p class="text-sm font-semibold text-slate-800">Paystack</p>
                        <p class="text-xs text-slate-400">paystack.com</p>
                    </div>
                </label>
                <label class="flex-1 flex items-center space-x-3 p-3 border-2 rounded-xl cursor-pointer transition-all
                    <?php if (setting('payment_provider', 'paystack') === 'moolre'): ?>border-green-500 bg-green-50<?php else: ?>border-slate-200 hover:border-slate-300<?php endif; ?>">
                    <input type="radio" name="payment_provider" value="moolre"
                        <?php if (setting('payment_provider', 'paystack') === 'moolre'): ?>checked<?php endif; ?>
                        class="accent-green-600">
                    <div>
                        <p class="text-sm font-semibold text-slate-800">Moolre</p>
                        <p class="text-xs text-slate-400">moolre.com</p>
                    </div>
                </label>
            </div>
        </div>

        <div class="pt-2 border-t border-slate-100">
            <label class="block text-sm font-semibold text-slate-700 mb-3">Result Checker</label>
            <div class="flex items-center justify-between p-4 border-2 rounded-xl transition-all
                <?php if (setting('checker_available','0') === '1'): ?>border-green-500 bg-green-50<?php else: ?>border-slate-200 bg-slate-50<?php endif; ?>">
                <div>
                    <p class="text-sm font-semibold text-slate-800">WAEC / BECE Checker</p>
                    <p class="text-xs text-slate-400 mt-0.5">Allow users to purchase result checker pins</p>
                </div>
                <button type="button" onclick="toggleChecker(this)"
                    id="checkerToggleBtn"
                    class="relative ml-4 w-12 h-6 rounded-full transition-colors duration-200 focus:outline-none
                        <?php if (setting('checker_available','0') === '1'): ?>bg-green-500<?php else: ?>bg-slate-300<?php endif; ?>">
                    <span id="checkerThumb"
                        class="absolute top-0.5 left-0.5 w-5 h-5 bg-white rounded-full shadow transition-transform duration-200
                        <?php if (setting('checker_available','0') === '1'): ?>translate-x-6<?php else: ?>translate-x-0<?php endif; ?>">
                    </span>
                </button>
                <input type="hidden" name="checker_available" id="checkerInput" value="<?php if (setting('checker_available','0') === '1'): ?>1<?php else: ?>0<?php endif; ?>">
            </div>
        </div>

        <!-- Low Balance Alert Thresholds -->
        <div class="pt-2 border-t border-slate-100">
            <h2 class="text-sm font-semibold text-slate-700 mb-3">Low Balance Alerts</h2>
            <p class="text-xs text-slate-400 mb-3">You'll receive an email alert when any balance drops below these thresholds.</p>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Data Provider Wallet (GH₵)</label>
                    <input type="number" name="balance_alert_threshold"
                        value="<?= e(setting('balance_alert_threshold','50')) ?>" min="0" step="1"
                        class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <p class="text-xs text-slate-400 mt-1">ElsBee & DataMart wallets</p>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">SMS Credits</label>
                    <input type="number" name="sms_balance_alert_threshold"
                        value="<?= e(setting('sms_balance_alert_threshold','50')) ?>" min="0" step="1"
                        class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <p class="text-xs text-slate-400 mt-1">Arkesel & Wigal SMS credits</p>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Admin Wallet (GH₵)</label>
                    <input type="number" name="admin_wallet_alert_threshold"
                        value="<?= e(setting('admin_wallet_alert_threshold','20')) ?>" min="0" step="1"
                        class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <p class="text-xs text-slate-400 mt-1">Your site wallet balance</p>
                </div>
            </div>
        </div>

        <div class="pt-2">
            <button type="submit" onclick="setButtonLoading(this)"
                class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 rounded-xl transition-all">
                Save Settings
            </button>
        </div>
    </form>

    <div class="mt-4 p-4 bg-slate-50 border border-slate-200 rounded-2xl text-xs text-slate-500 space-y-1">
        <p>⚡ Changes take effect immediately for all new orders.</p>
        <p>📦 Existing pending orders continue with their original provider.</p>
        <p>🔗 Make sure your DataMart webhook is set to: <code class="font-mono bg-white px-1 py-0.5 rounded border"><?= e(rtrim((string) \App\Core\Env::get('APP_URL',''),'/').'/webhook/datamart') ?></code></p>
    </div>
</div>

<script>
function toggleChecker(btn) {
    var input = document.getElementById('checkerInput');
    var thumb = document.getElementById('checkerThumb');
    var row   = btn.closest('.flex');
    var on    = input.value !== '1';
    input.value = on ? '1' : '0';
    btn.classList.toggle('bg-green-500', on);
    btn.classList.toggle('bg-slate-300', !on);
    thumb.classList.toggle('translate-x-6', on);
    thumb.classList.toggle('translate-x-0', !on);
    row.className = on
        ? 'flex items-center justify-between p-4 border-2 rounded-xl transition-all border-green-500 bg-green-50'
        : 'flex items-center justify-between p-4 border-2 rounded-xl transition-all border-slate-200 bg-slate-50';
}
</script>

