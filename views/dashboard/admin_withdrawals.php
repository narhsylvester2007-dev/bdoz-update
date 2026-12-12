
<h1 class="text-2xl font-bold mb-6">Withdrawal Requests</h1>

<!-- Withdrawal Notice -->
<div class="glass-card rounded-2xl p-5 mb-6">
    <h2 class="font-bold text-sm mb-3">📢 Withdrawal Notice <span class="text-xs font-normal text-slate-400 ml-1">Shown to agents & subagents on the withdrawal page</span></h2>
    <form method="POST" action="/admin/withdrawals/notice" class="flex items-center gap-3"><?= csrf_field() ?>
        <input type="text" name="notice" value="<?= e($withdrawal_notice) ?>"
            placeholder="e.g. Withdrawals are processed every Monday and Friday..."
            class="flex-1 px-4 py-2.5 text-sm border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 bg-white">
        <button type="submit"
            class="px-4 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700 whitespace-nowrap" onclick="setButtonLoading(this)">
            Save Notice
        </button>
        <?php if ($withdrawal_notice): ?>
        <a href="/admin/withdrawals/notice"
            onclick="this.closest('form').querySelector('input').value=''; return false;"
            class="px-4 py-2.5 bg-slate-100 text-slate-600 text-sm font-semibold rounded-xl hover:bg-slate-200 whitespace-nowrap"
            title="Clear notice">Clear</a>
        <?php endif; ?>
    </form>
    <?php if ($withdrawal_notice): ?>
    <p class="text-xs text-amber-600 mt-2">⚠️ Active notice: "<?= e($withdrawal_notice) ?>"</p>
    <?php else: ?>
    <p class="text-xs text-slate-400 mt-2">No active notice. Leave blank and save to clear.</p>
    <?php endif; ?>
</div>

<!-- Commission Transfer Limit -->
<div class="glass-card rounded-2xl p-5 mb-6">
    <h2 class="font-bold text-sm mb-3">💸 Commission → Wallet Transfer Limit <span class="text-xs font-normal text-slate-400 ml-1">Max amount agents can move from commission to top-up wallet per request. Set to 0 for no limit.</span></h2>
    <form method="POST" action="/admin/withdrawals/commission-transfer-limit" class="flex items-center gap-3"><?= csrf_field() ?>
        <div class="relative flex-1 max-w-xs">
            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm font-semibold">GH₵</span>
            <input type="number" name="limit" value="<?= e($commission_transfer_limit) ?>" min="0" step="0.01"
                placeholder="0 = no limit"
                class="w-full pl-10 pr-4 py-2.5 text-sm border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 bg-white">
        </div>
        <button type="submit"
            class="px-4 py-2.5 bg-green-600 text-white text-sm font-semibold rounded-xl hover:bg-green-700 whitespace-nowrap" onclick="setButtonLoading(this)">
            Save Limit
        </button>
    </form>
    <?php if ($commission_transfer_limit && $commission_transfer_limit !== '0'): ?>
    <p class="text-xs text-green-600 mt-2">💸 Active limit: GH₵<?= e($commission_transfer_limit) ?> per transfer</p>
    <?php else: ?>
    <p class="text-xs text-slate-400 mt-2">No limit set. Agents can transfer any amount up to their commission balance.</p>
    <?php endif; ?>
</div>

<!-- Withdrawal Limit -->
<div class="glass-card rounded-2xl p-5 mb-6">
    <h2 class="font-bold text-sm mb-3">🔒 Withdrawal Limit <span class="text-xs font-normal text-slate-400 ml-1">Maximum amount per withdrawal request. Set to 0 for no limit.</span></h2>
    <form method="POST" action="/admin/withdrawals/limit" class="flex items-center gap-3"><?= csrf_field() ?>
        <div class="relative flex-1 max-w-xs">
            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm font-semibold">GH₵</span>
            <input type="number" name="limit" value="<?= e($withdrawal_limit) ?>" min="0" step="0.01"
                placeholder="0 = no limit"
                class="w-full pl-10 pr-4 py-2.5 text-sm border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 bg-white">
        </div>
        <button type="submit"
            class="px-4 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700 whitespace-nowrap">
            Save Limit
        </button>
    </form>
    <?php if ($withdrawal_limit && $withdrawal_limit !== '0'): ?>
    <p class="text-xs text-blue-600 mt-2">🔒 Active limit: GH₵<?= e($withdrawal_limit) ?> per withdrawal</p>
    <?php else: ?>
    <p class="text-xs text-slate-400 mt-2">No limit set. Agents can withdraw any amount up to their balance.</p>
    <?php endif; ?>
</div>

<!-- Minimum Withdrawal -->
<div class="glass-card rounded-2xl p-5 mb-6">
    <h2 class="font-bold text-sm mb-3">⬇️ Minimum Withdrawal <span class="text-xs font-normal text-slate-400 ml-1">Minimum amount agents can request. Default is GH₵20.00.</span></h2>
    <form method="POST" action="/admin/withdrawals/min" class="flex items-center gap-3"><?= csrf_field() ?>
        <div class="relative flex-1 max-w-xs">
            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm font-semibold">GH₵</span>
            <input type="number" name="min" value="<?= e($withdrawal_min) ?>" min="1" step="0.01"
                placeholder="20.00"
                class="w-full pl-10 pr-4 py-2.5 text-sm border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 bg-white">
        </div>
        <button type="submit"
            class="px-4 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700 whitespace-nowrap" onclick="setButtonLoading(this)">
            Save Minimum
        </button>
    </form>
    <p class="text-xs text-blue-600 mt-2">⬇️ Current minimum: GH₵<?= e($withdrawal_min) ?></p>
</div>

<!-- Default Withdrawal Method Toggle -->
<div class="glass-card rounded-2xl p-5 mb-6">
    <h2 class="font-bold text-sm mb-3">⚙️ Default Withdrawal Method <span class="text-xs font-normal text-slate-400 ml-1">Default processor for new withdrawal requests.</span></h2>
    <form method="POST" action="/admin/withdrawals/method" class="flex items-center gap-3"><?= csrf_field() ?>
        <select name="withdrawal_method" class="px-4 py-2.5 text-sm border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 bg-white">
            <option value="manual" <?php if ($withdrawal_method === 'manual'): ?>selected<?php endif; ?>>Manual</option>
            <option value="paystack" <?php if ($withdrawal_method === 'paystack'): ?>selected<?php endif; ?>>Paystack</option>
            <option value="datamart" <?php if ($withdrawal_method === 'datamart'): ?>selected<?php endif; ?>>DataMart</option>
        </select>
        <button type="submit"
            class="px-4 py-2.5 bg-indigo-600 text-white text-sm font-semibold rounded-xl hover:bg-indigo-700 whitespace-nowrap" onclick="setButtonLoading(this)">
            Save Method
        </button>
    </form>
    <p class="text-xs text-slate-500 mt-2">Current default: <strong class="text-slate-700"><?= e($withdrawal_method) ?></strong></p>
</div>

<!-- Pending -->
<div class="glass-card rounded-2xl overflow-hidden table-scroll mb-8">
    <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
        <h2 class="font-bold">Pending <span class="ml-2 bg-amber-100 text-amber-600 text-xs font-bold px-2 py-0.5 rounded-full"><?= count($pending) ?></span></h2>
    </div>
    <table class="w-full text-sm">
        <thead class="bg-slate-50">
            <tr>
                <th class="text-left px-6 py-3 font-semibold text-slate-500">#</th>
                <th class="text-left px-6 py-3 font-semibold text-slate-500">User</th>
                <th class="text-left px-6 py-3 font-semibold text-slate-500">Amount</th>
                <th class="text-left px-6 py-3 font-semibold text-slate-500">Network</th>
                <th class="text-left px-6 py-3 font-semibold text-slate-500">Number</th>
                <th class="text-left px-6 py-3 font-semibold text-slate-500">Date</th>
                <th class="text-left px-6 py-3 font-semibold text-slate-500">Action</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <?php if ($pending): foreach ($pending as $wr): ?>
            <tr class="hover:bg-slate-50">
                <td class="px-6 py-4 text-slate-400 text-xs">#<?= e($wr['id']) ?></td>
                <td class="px-6 py-4 font-semibold"><?= e($wr['username']) ?></td>
                <td class="px-6 py-4 font-bold text-green-600">GH₵<?= e(number_format((float)$wr['amount'], 2, '.', '')) ?></td>
                <td class="px-6 py-4"><?= e($wr['momo_network']) ?></td>
                <td class="px-6 py-4 font-mono"><?= e($wr['momo_number']) ?></td>
                <td class="px-6 py-4 text-slate-400 text-xs"><?= e(dt($wr['created_at'],'d M Y H:i')) ?></td>
                <td class="px-6 py-4">
                    <div class="flex flex-wrap gap-2">
                        <!-- Manual approve -->
                        <form method="POST" action="/admin/withdrawals/<?= e($wr['id']) ?>/approve"><?= csrf_field() ?>
                            <input type="hidden" name="note" value="Payment sent manually via mobile money">
                            <button type="submit"
                                onclick="setButtonLoading(this)"
                                class="px-3 py-1.5 bg-green-600 text-white text-xs font-semibold rounded-lg hover:bg-green-700 flex items-center gap-1">
                                <i data-lucide="check" class="w-3 h-3"></i> Manual
                            </button>
                        </form>
                        <!-- Paystack auto-transfer -->
                        <form method="POST" action="/admin/withdrawals/<?= e($wr['id']) ?>/approve-paystack"><?= csrf_field() ?>
                            <button type="submit"
                                onclick="if(confirm('Send this withdrawal via Paystack?')){setButtonLoading(this);return true;}return false;"
                                class="px-3 py-1.5 bg-blue-600 text-white text-xs font-semibold rounded-lg hover:bg-blue-700 flex items-center gap-1">
                                <i data-lucide="zap" class="w-3 h-3"></i> Paystack
                            </button>
                        </form>
                        <!-- DataMart auto-transfer -->
                        <form method="POST" action="/admin/withdrawals/<?= e($wr['id']) ?>/approve-datamart"><?= csrf_field() ?>
                            <button type="submit"
                                onclick="if(confirm('Send this withdrawal via DataMart?')){setButtonLoading(this);return true;}return false;"
                                class="px-3 py-1.5 bg-purple-600 text-white text-xs font-semibold rounded-lg hover:bg-purple-700 flex items-center gap-1">
                                <i data-lucide="send" class="w-3 h-3"></i> DataMart
                            </button>
                        </form>
                        <!-- Reject -->
                        <form method="POST" action="/admin/withdrawals/<?= e($wr['id']) ?>/reject"><?= csrf_field() ?>
                            <input type="hidden" name="note" value="Rejected by admin">
                            <button type="submit"
                                onclick="if(confirm('Reject and refund this withdrawal?')){setButtonLoading(this);return true;}return false;"
                                class="px-3 py-1.5 bg-red-50 text-red-600 text-xs font-semibold rounded-lg hover:bg-red-100 border border-red-200">
                                Reject
                            </button>
                        </form>
                    </div>
                </td>
            </tr>
            <?php endforeach; else: ?>
            <tr><td colspan="7" class="px-6 py-8 text-center text-slate-400">No pending requests</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- History -->
<div class="glass-card rounded-2xl overflow-hidden table-scroll overflow-x-auto">
    <div class="px-6 py-4 border-b border-slate-100">
        <h2 class="font-bold">Recent History</h2>
    </div>
    <table class="w-full text-sm">
        <thead class="bg-slate-50">
            <tr>
                <th class="text-left px-6 py-3 font-semibold text-slate-500">User</th>
                <th class="text-left px-6 py-3 font-semibold text-slate-500">Amount</th>
                <th class="text-left px-6 py-3 font-semibold text-slate-500">Number</th>
                <th class="text-left px-6 py-3 font-semibold text-slate-500">Status</th>
                <th class="text-left px-6 py-3 font-semibold text-slate-500">Note</th>
                <th class="text-left px-6 py-3 font-semibold text-slate-500">Date</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <?php if ($history): foreach ($history as $wr): ?>
            <tr class="hover:bg-slate-50">
                <td class="px-6 py-3 font-semibold"><?= e($wr['username']) ?></td>
                <td class="px-6 py-3 font-bold">GH₵<?= e(number_format((float)$wr['amount'], 2, '.', '')) ?></td>
                <td class="px-6 py-3 font-mono text-xs"><?= e($wr['momo_number']) ?></td>
                <td class="px-6 py-3">
                    <span class="text-[10px] font-bold uppercase px-2 py-1 rounded-full
                        <?php if ($wr['status'] === 'approved'): ?>bg-green-100 text-green-600
                        <?php else: ?>bg-red-100 text-red-600<?php endif; ?>">
                        <?= e($wr['status']) ?>
                    </span>
                </td>
                <td class="px-6 py-3 text-slate-400 text-xs"><?= e($wr['note'] ?: '?') ?></td>
                <td class="px-6 py-3 text-slate-400 text-xs"><?= e(dt($wr['created_at'],'d M Y H:i')) ?></td>
            </tr>
            <?php endforeach; else: ?>
            <tr><td colspan="6" class="px-6 py-8 text-center text-slate-400">No history yet</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>
