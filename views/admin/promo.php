<h1 class="text-2xl font-bold mb-2">Promo Codes</h1>
<p class="text-slate-500 text-sm mb-6">Generate giveaway codes for agents and subagents to claim free data bundles.</p>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

    <!-- Left column: Generate + Reward -->
    <div class="lg:col-span-1 space-y-6">

        <!-- Generate Form -->
        <form method="POST" class="glass-card rounded-2xl p-6 space-y-4"><?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <h2 class="font-bold text-slate-800">Generate Codes</h2>

            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">Network</label>
                <select name="network" required class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <?php foreach ($networks as $net): ?>
                    <option value="<?= e($net) ?>"><?= e($net) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">Volume (e.g. 1GB)</label>
                <input type="text" name="volume" required placeholder="1GB"
                    class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">Max Uses per Code</label>
                <input type="number" name="max_uses" value="1" min="1" max="100"
                    class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">Number of Codes</label>
                <input type="number" name="count" value="1" min="1" max="50"
                    class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">Expires On (optional)</label>
                <input type="date" name="expires_at"
                    class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <button type="submit" onclick="setButtonLoading(this)"
                class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 rounded-xl transition-all">
                Generate
            </button>
        </form>

        <!-- Month/Year filter for agent list (separate GET form) -->
        <form method="GET" action="/admin/promo-codes" class="glass-card rounded-2xl p-4 flex items-center gap-3 flex-wrap">
            <span class="text-xs font-semibold text-slate-500">Filter agents by month:</span>
            <select name="reward_month" class="border border-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-amber-500 bg-white">
                <?php foreach (range(1,12) as $m): $name = gmdate('F', gmmktime(0,0,0,$m,1,2024)); ?>
                <option value="<?= e($m) ?>" <?= $m === $filter_month ? 'selected' : '' ?>><?= e($name) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="reward_year" class="border border-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-amber-500 bg-white">
                <?php for ($y=$now_year; $y>2024; $y--): ?>
                <option value="<?= e($y) ?>" <?= $y === $filter_year ? 'selected' : '' ?>><?= e($y) ?></option>
                <?php endfor; ?>
            </select>
            <button type="submit" class="px-4 py-2 bg-amber-500 hover:bg-amber-600 text-white text-sm font-semibold rounded-lg transition-all">
                Filter
            </button>
        </form>

        <!-- Reward Agents Form -->
        <form method="POST" action="/admin/promo-codes/reward" class="glass-card rounded-2xl p-6 space-y-4"><?= csrf_field() ?>
            <div class="flex items-center space-x-2 mb-1">
                <span class="text-lg">🏆</span>
                <h2 class="font-bold text-slate-800">Reward Best Agents</h2>
            </div>
            <p class="text-xs text-slate-400">Each selected agent gets a unique promo code emailed to them personally.</p>

            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">Network</label>
                <select name="reward_network" required class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-amber-500">
                    <?php foreach ($networks as $net): ?>
                    <option value="<?= e($net) ?>"><?= e($net) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">Volume (e.g. 2GB)</label>
                <input type="text" name="reward_volume" required placeholder="2GB"
                    class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-amber-500">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">Expires On (optional)</label>
                <input type="date" name="reward_expires_at"
                    class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-amber-500">
            </div>

            <div>
                <div class="flex items-center justify-between mb-2">
                    <label class="block text-xs font-semibold text-slate-500">Select Agents to Reward</label>
                    <span class="text-xs text-amber-600 font-semibold">
                        <?= e(gmdate('M', gmmktime(0,0,0,$filter_month,1,2024))) ?> <?= e($filter_year) ?>
                    </span>
                </div>
                <div class="space-y-1 max-h-64 overflow-y-auto border border-slate-200 rounded-xl p-2">
                    <?php if ($leaderboard): foreach ($leaderboard as $agent): ?>
                    <label class="flex items-center space-x-3 p-2 rounded-lg hover:bg-amber-50 cursor-pointer transition-all">
                        <input type="checkbox" name="reward_agents[]" value="<?= e($agent['id']) ?>"
                            class="accent-amber-500 w-4 h-4 shrink-0">
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-semibold text-slate-800 truncate"><?= e($agent['username']) ?></p>
                            <p class="text-xs text-slate-400"><?= e($agent['role']) ?> · GH₵<?= e(number_format((float)$agent['sales'],2,'.','')) ?> · <?= e($agent['orders']) ?> orders</p>
                        </div>
                    </label>
                    <?php endforeach; else: ?>
                    <p class="text-xs text-slate-400 text-center py-4">No agents found</p>
                    <?php endif; ?>
                </div>
                <div class="flex space-x-2 mt-2">
                    <button type="button" onclick="selectAll()" class="text-xs text-blue-600 hover:underline">Select all</button>
                    <span class="text-slate-300">|</span>
                    <button type="button" onclick="clearAll()" class="text-xs text-slate-500 hover:underline">Clear</button>
                </div>
            </div>

            <button type="submit"
                onclick="if(confirm('Send unique promo codes to all selected agents?')){setButtonLoading(this);return true;}return false;"
                class="w-full bg-amber-500 hover:bg-amber-600 text-white font-bold py-3 rounded-xl transition-all">
                🎁 Send Reward Codes
            </button>
        </form>
    </div>

    <!-- Codes Table -->
    <div class="lg:col-span-2">
        <div class="glass-card rounded-2xl overflow-hidden">
            <div class="p-4 border-b border-slate-100 flex items-center justify-between">
                <h2 class="font-bold text-slate-800">All Codes (<?= e(count($codes)) ?>)</h2>
            </div>
            <?php if ($codes): ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-xs font-semibold text-slate-500 uppercase">
                        <tr>
                            <th class="px-4 py-3 text-left">Code</th>
                            <th class="px-4 py-3 text-left">Bundle</th>
                            <th class="px-4 py-3 text-left">Uses</th>
                            <th class="px-4 py-3 text-left">Expires</th>
                            <th class="px-4 py-3 text-left">Status</th>
                            <th class="px-4 py-3 text-left">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($codes as $c): ?>
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 font-mono font-bold text-blue-600 text-base tracking-widest"><?= e($c['code']) ?></td>
                            <td class="px-4 py-3">
                                <span class="font-semibold"><?= e($c['network']) ?></span>
                                <span class="text-slate-500"><?= e($c['volume']) ?></span>
                            </td>
                            <td class="px-4 py-3">
                                <span class="<?php if ($c['uses'] >= $c['max_uses']): ?>text-red-500<?php else: ?>text-green-600<?php endif; ?> font-semibold">
                                    <?= e($c['uses']) ?>/<?= e($c['max_uses']) ?>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-slate-500 text-xs">
                                <?= $c['expires_at'] ? e(dt($c['expires_at'], 'd M Y')) : '&#8212;' ?>
                            </td>
                            <td class="px-4 py-3">
                                <?php if ($c['is_active'] && $c['uses'] < $c['max_uses'] && (!$c['expires_at'] || $c['expires_at'] >= gmdate('Y-m-d H:i:s'))): ?>
                                <span class="px-2 py-0.5 bg-green-100 text-green-700 rounded-full text-xs font-bold">Active</span>
                                <?php else: ?>
                                <span class="px-2 py-0.5 bg-slate-100 text-slate-500 rounded-full text-xs font-bold">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex space-x-2">
                                    <?php if ($c['is_active']): ?>
                                    <form method="POST"><?= csrf_field() ?>
                                        <input type="hidden" name="action" value="deactivate">
                                        <input type="hidden" name="code_id" value="<?= e($c['id']) ?>">
                                         <button type="submit" onclick="setButtonLoading(this)" class="text-xs text-amber-600 hover:underline">Disable</button>
                                    </form>
                                    <?php endif; ?>
                                    <form method="POST" onsubmit="return confirm('Delete this code?')"><?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="code_id" value="<?= e($c['id']) ?>">
                                         <button type="submit" onclick="setButtonLoading(this)" class="text-xs text-red-500 hover:underline">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="p-8 text-center text-slate-400">
                <i data-lucide="gift" class="w-10 h-10 mx-auto mb-2 opacity-30"></i>
                <p class="text-sm">No promo codes yet. Generate one to get started.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function selectAll() {
    document.querySelectorAll('input[name="reward_agents[]"]').forEach(cb => cb.checked = true);
}
function clearAll() {
    document.querySelectorAll('input[name="reward_agents[]"]').forEach(cb => cb.checked = false);
}
</script>
