
<h1 class="text-2xl font-bold mb-2">Withdraw Funds</h1>
<p class="text-slate-500 text-sm mb-6">Request a withdrawal to your mobile money account. Admin processes payments manually.</p>

<?php if ($withdrawal_notice): ?>
<div class="mb-6 flex items-start space-x-3 p-4 bg-amber-50 border border-amber-200 rounded-2xl">
    <span class="text-amber-500 text-lg mt-0.5">📢</span>
    <div>
        <p class="text-sm font-semibold text-amber-800">Withdrawal Notice</p>
        <p class="text-sm text-amber-700 mt-0.5"><?= e($withdrawal_notice) ?></p>
    </div>
</div>
<?php endif; ?>

<?php if (in_array(current_user()['role'], ['agent','subagent'], true) && (float)$commission_balance > 0): ?>
<!-- Commission → Top-up Wallet transfer card -->
<div class="mb-6 max-w-md bg-gradient-to-br from-green-50 to-emerald-50 border border-green-200 rounded-2xl p-5">
    <div class="flex items-center space-x-3 mb-3">
        <div class="w-9 h-9 bg-green-100 rounded-xl flex items-center justify-center">
            <i data-lucide="arrow-right-left" class="w-4 h-4 text-green-600"></i>
        </div>
        <div>
            <p class="font-bold text-slate-800 text-sm">Move Commission to Top-up Wallet</p>
            <p class="text-xs text-slate-500">Instantly transfer earnings to your spendable balance</p>
        </div>
    </div>
    <div class="flex items-center justify-between mb-4 p-3 bg-white rounded-xl border border-green-100">
        <div class="text-center flex-1">
            <p class="text-[10px] font-bold uppercase text-slate-400 tracking-wide">Commission</p>
            <p class="font-bold text-green-600">GH₵<?= e(number_format((float)$commission_balance, 2, '.', '')) ?></p>
        </div>
        <i data-lucide="arrow-right" class="w-4 h-4 text-slate-400 mx-2"></i>
        <div class="text-center flex-1">
            <p class="text-[10px] font-bold uppercase text-slate-400 tracking-wide">Top-up Wallet</p>
            <p class="font-bold text-blue-600">GH₵<?= e(number_format((float)$wallet_balance, 2, '.', '')) ?></p>
        </div>
    </div>
    <?php $transfer_limit_f = (float)$commission_transfer_limit; ?>
    <?php $transfer_max_f = $transfer_limit_f > 0 ? min((float)$commission_balance, $transfer_limit_f) : (float)$commission_balance; ?>
    <?php if ($transfer_limit_f > 0): ?>
    <div class="flex items-center gap-2 mb-3 px-3 py-2 bg-blue-50 border border-blue-100 rounded-xl text-xs">
        <i data-lucide="lock" class="w-3 h-3 text-blue-500 shrink-0"></i>
        <span class="text-blue-700">Max transfer per request: <strong>GH₵<?= e(number_format((float)$transfer_limit_f, 2, '.', '')) ?></strong></span>
    </div>
    <?php endif; ?>
    <form method="POST" action="/withdraw/commission-to-wallet" class="space-y-3"><?= csrf_field() ?><input type="hidden" name="transfer_token" value="<?= e($transfer_token) ?>">
        <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">Amount to Transfer (GH₵)</label>
            <input type="number" name="amount" step="0.01" min="0.01"
                max="<?= e(number_format((float)$transfer_max_f, 2, '.', '')) ?>"
                required placeholder="e.g. 5.00"
                class="glass-input w-full px-4 py-2.5 rounded-xl text-sm transition-all">
            <p class="text-xs text-slate-400 mt-1">
                Available: GH₵<?= e(number_format((float)$commission_balance, 2, '.', '')) ?>
                <?php if ($transfer_limit_f > 0): ?> — Max: GH₵<?= e(number_format((float)$transfer_limit_f, 2, '.', '')) ?><?php endif; ?>
            </p>
        </div>
        <button type="submit"
            class="w-full bg-green-600 hover:bg-green-700 text-white font-bold py-2.5 rounded-xl text-sm transition-all" onclick="setButtonLoading(this)">
            Transfer to Top-up Wallet
        </button>
    </form>
</div>
<?php endif; ?>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
    <!-- Request Form -->
    <div class="glass-card rounded-2xl p-6">
        <div class="flex items-center justify-between mb-5">
            <h2 class="font-bold">New Withdrawal</h2>
            <div class="text-right">
                <?php if (in_array(current_user()['role'], ['agent','subagent'], true)): ?>
                <p class="text-xs text-slate-400">Commission Balance</p>
                <p class="font-bold text-green-600">GH₵<?= e(number_format((float)$commission_balance, 2, '.', '')) ?></p>
                <p class="text-xs text-slate-400 mt-1">Top-up Balance</p>
                <p class="text-sm font-semibold text-slate-600">GH₵<?= e(number_format((float)$wallet_balance, 2, '.', '')) ?></p>
                <?php else: ?>
                <p class="text-xs text-slate-400">Available</p>
                <p class="font-bold text-green-600">GH₵<?= e(number_format((float)$wallet_balance, 2, '.', '')) ?></p>
                <?php endif; ?>
            </div>
        </div>
        <?php $available_f = in_array(current_user()['role'], ['agent','subagent'], true) ? (float)$commission_balance : (float)$wallet_balance; ?>
        <?php $limit_f = (float)$withdrawal_limit; ?>
        <?php $max_f = $limit_f > 0 ? min($available_f,$limit_f) : $available_f; ?>
        <!-- Limits info bar -->
        <div class="flex items-center gap-3 mb-4 p-3 bg-slate-50 border border-slate-200 rounded-xl text-xs flex-wrap">
            <div class="flex items-center gap-1.5">
                <span class="text-slate-400 font-semibold uppercase tracking-wide">Min</span>
                <span class="font-bold text-slate-700">GH₵<?= e(number_format((float)$min, 2, '.', '')) ?></span>
            </div>
            <span class="text-slate-300">|</span>
            <?php if ($limit_f > 0): ?>
            <div class="flex items-center gap-1.5">
                <span class="text-slate-400 font-semibold uppercase tracking-wide">Max</span>
                <span class="font-bold text-blue-600">GH₵<?= e(number_format((float)$limit_f, 2, '.', '')) ?></span>
            </div>
            <span class="text-slate-300">|</span>
            <?php endif; ?>
            <div class="flex items-center gap-1.5">
                <span class="text-slate-400 font-semibold uppercase tracking-wide">Available</span>
                <span class="font-bold text-green-600">GH₵<?= e(number_format((float)$available_f, 2, '.', '')) ?></span>
            </div>
        </div>
        <form method="POST" action="/withdraw/request" class="space-y-4" id="withdraw-request-form"><?= csrf_field() ?>
            <div>
                <label class="block text-sm font-semibold text-slate-700 mb-2">Amount (GH₵)</label>
                <input type="number" name="amount" step="0.01"
                    min="<?= e($min) ?>"
                    max="<?= e(number_format((float)$max_f, 2, '.', '')) ?>"
                    required
                    placeholder="Min GH₵<?= e(number_format((float)$min, 2, '.', '')) ?><?php if ($limit_f > 0): ?> — Max GH₵<?= e(number_format((float)$limit_f, 2, '.', '')) ?><?php endif; ?>"
                    class="glass-input w-full px-4 py-3 rounded-xl transition-all"
                    oninput="document.getElementById('estFee').textContent = '0.00'; document.getElementById('estTotal').textContent = '0.00';">
                <p class="text-xs text-slate-500 mt-1">
                    Platform fee: <span class="font-semibold text-slate-700">2.5%</span>
                    &nbsp;|&nbsp;Estimated fee: GH₵<span id="estFee" class="font-semibold text-slate-700">0.00</span>
                    &nbsp;|&nbsp;Total charge: GH₵<span id="estTotal" class="font-semibold text-slate-700">0.00</span>
                </p>
                <script>
                (function() {
                    var input = document.querySelector('#withdraw-request-form input[name="amount"]');
                    var feeEl = document.getElementById('estFee');
                    var totalEl = document.getElementById('estTotal');
                    if (!input || !feeEl || !totalEl) return;
                    var FEE_PERCENT = 0.025;
                    input.addEventListener('input', function() {
                        var val = parseFloat(input.value || '0');
                        var fee = val * FEE_PERCENT;
                        var total = val + fee;
                        feeEl.textContent = isNaN(fee) ? '0.00' : fee.toFixed(2);
                        totalEl.textContent = isNaN(total) ? '0.00' : total.toFixed(2);
                    });
                })();
                </script>
            </div>
            <div>
                <label class="block text-sm font-semibold text-slate-700 mb-2">Mobile Money Network</label>
                <select name="momo_network" required class="glass-input w-full px-4 py-3 rounded-xl transition-all">
                    <option value="">-- Select Network --</option>
                    <option value="MTN">MTN Mobile Money</option>
                    <option value="AT">AirtelTigo Cash</option>
                    <option value="Telecel">Telecel Cash</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-semibold text-slate-700 mb-2">Mobile Money Number</label>
                <input type="tel" name="momo_number" required placeholder="0241899321"
                    class="glass-input w-full px-4 py-3 rounded-xl transition-all">
            </div>
            <div class="p-3 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-700">
                <?php if (in_array(current_user()['role'], ['agent','subagent'], true)): ?>
                ⚠️ Withdrawals are paid from your <strong>Commission Balance</strong>. Your top-up balance is for buying data only.
                <?php else: ?>
                ⚠️ Amount is deducted from your wallet immediately. If rejected, it will be refunded.
                <?php endif; ?>
            </div>
            <button type="submit" class="glass-btn ripple w-full text-white font-bold py-3 rounded-xl" onclick="setButtonLoading(this)">
                Request Withdrawal
            </button>
        </form>
    </div>

    <!-- History -->
    <div class="glass-card rounded-2xl p-6">
        <h2 class="font-bold mb-5">Withdrawal History</h2>
        <?php if ($requests): ?>
        <div class="space-y-3">
            <?php foreach ($requests as $wr): ?>
            <div class="p-4 bg-slate-50 rounded-xl border border-slate-100">
                <div class="flex items-center justify-between mb-1">
                    <span class="font-bold text-sm">GH₵<?= e(number_format((float)$wr['amount'], 2, '.', '')) ?></span>
                    <span class="text-[10px] font-bold uppercase px-2 py-1 rounded-full
                        <?php if ($wr['status'] === 'approved'): ?>bg-green-100 text-green-600
                        <?php elseif ($wr['status'] === 'rejected'): ?>bg-red-100 text-red-600
                        <?php else: ?>bg-amber-100 text-amber-600<?php endif; ?>">
                        <?= e($wr['status']) ?>
                    </span>
                </div>
                <p class="text-xs text-slate-500"><?= e($wr['momo_network']) ?> • <?= e($wr['momo_number']) ?></p>
                <?php if ($wr['note']): ?><p class="text-xs text-slate-400 mt-1"><?= e($wr['note']) ?></p><?php endif; ?>
                <p class="text-[10px] text-slate-400 mt-1"><?= e(dt($wr['created_at'],'d M Y H:i')) ?></p>
            </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <p class="text-slate-400 text-sm text-center py-8">No withdrawal requests yet</p>
        <?php endif; ?>
    </div>
</div>
