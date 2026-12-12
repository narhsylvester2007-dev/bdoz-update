<?php
$filterMonth = (int)($_GET['month'] ?? gmdate('n'));
$filterYear = (int)($_GET['year'] ?? gmdate('Y'));
$username = (string)(\App\Core\Auth::user()['username'] ?? '');
?>
<h1 class="text-2xl font-bold mb-6">🏆 Agent Leaderboard</h1>

<!-- Tabs -->
<div class="flex flex-wrap items-center gap-3 mb-6">
    <div class="flex space-x-1 bg-slate-100 p-1 rounded-xl">
        <button onclick="showTab('week')" id="tab-week"
            class="px-4 py-2 text-sm font-semibold rounded-lg bg-blue-600 text-white transition-all">
            This Week
        </button>
        <button onclick="showTab('month')" id="tab-month"
            class="px-4 py-2 text-sm font-semibold rounded-lg text-slate-600 hover:bg-slate-200 transition-all">
            This Month
        </button>
        <button onclick="showTab('alltime')" id="tab-alltime"
            class="px-4 py-2 text-sm font-semibold rounded-lg text-slate-600 hover:bg-slate-200 transition-all">
            All Time
        </button>
        <?php if (!empty($boards['Selected Month'])): ?>
        <button onclick="showTab('custom')" id="tab-custom"
            class="px-4 py-2 text-sm font-semibold rounded-lg bg-indigo-600 text-white transition-all">
            <?php for ($m=1;$m<=12;$m++): $name=gmdate('M',mktime(0,0,0,$m,1,2000)); ?><?php if ($m === $filterMonth): ?><?= e($name) ?><?php endif ?><?php endfor ?> <?= e($filterYear) ?>
        </button>
        <?php endif ?>
    </div>

    <!-- Month/Year filter -->
    <form method="GET" action="/leaderboard" class="flex items-center gap-2">
        <select name="month" class="border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
            <?php for ($m=1;$m<=12;$m++): $name=gmdate('F',mktime(0,0,0,$m,1,2000)); ?>
            <option value="<?= e($m) ?>" <?php if ($m === $filterMonth): ?>selected<?php endif ?>><?= e($name) ?></option>
            <?php endfor ?>
        </select>
        <select name="year" class="border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
            <?php for ($y=(int)gmdate('Y');$y>2024;$y--): ?>
            <option value="<?= e($y) ?>" <?php if ($y === $filterYear): ?>selected<?php endif ?>><?= e($y) ?></option>
            <?php endfor ?>
        </select>
        <button type="submit" onclick="setButtonLoading(this)" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold rounded-xl transition-all">
            Filter
        </button>
    </form>
</div>

<?php $boardTable = static function (array $board) use ($showEarnings, $username): void { ?>
<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 border-b border-slate-200">
            <tr>
                <th class="text-left px-6 py-3 font-semibold text-slate-600">Rank</th>
                <th class="text-left px-6 py-3 font-semibold text-slate-600">Agent</th>
                <th class="text-left px-6 py-3 font-semibold text-slate-600">Sales</th>
                <?php if ($showEarnings): ?>
                <th class="text-left px-6 py-3 font-semibold text-slate-600">Earnings</th>
                <?php endif ?>
                <th class="text-left px-6 py-3 font-semibold text-slate-600">Orders</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <?php foreach ($board as $i=>$agent): ?>
            <tr class="hover:bg-slate-50 <?php if ($agent['username'] === $username): ?>bg-blue-50<?php endif ?>">
                <td class="px-6 py-4">
                    <?php if ($i === 0): ?><span class="text-xl">🥇</span>
                    <?php elseif ($i === 1): ?><span class="text-xl">🥈</span>
                    <?php elseif ($i === 2): ?><span class="text-xl">🥉</span>
                    <?php else: ?><span class="text-slate-400 font-bold"><?= e($i+1) ?></span>
                    <?php endif ?>
                </td>
                <td class="px-6 py-4 font-semibold text-slate-800">
                    <?= e($agent['username']) ?>
                    <?php if ($agent['username'] === $username): ?>
                    <span class="ml-1 text-[10px] font-bold px-1.5 py-0.5 bg-blue-100 text-blue-600 rounded-full">You</span>
                    <?php endif ?>
                </td>
                <td class="px-6 py-4 font-bold text-slate-800">GH₵<?= e(number_format((float)$agent['sales'],2,'.','')) ?></td>
                <?php if ($showEarnings): ?>
                <td class="px-6 py-4 font-semibold text-green-600">GH₵<?= e(number_format((float)$agent['earnings'],2,'.','')) ?></td>
                <?php endif ?>
                <td class="px-6 py-4 text-slate-500"><?= e($agent['orders']) ?></td>
            </tr>
            <?php endforeach; if (!$board): ?>
            <tr><td colspan="<?= $showEarnings ? 4 : 3 ?>" class="px-6 py-12 text-center text-slate-400">No data yet</td></tr>
            <?php endif ?>
        </tbody>
    </table>
</div>
<?php }; ?>

<div id="board-week"><?php $boardTable($boards['This Week']); ?></div>
<div id="board-month" class="hidden"><?php $boardTable($boards['This Month']); ?></div>
<div id="board-alltime" class="hidden"><?php $boardTable($boards['All Time']); ?></div>
<?php if (!empty($boards['Selected Month'])): ?>
<div id="board-custom" class="hidden"><?php $boardTable($boards['Selected Month']); ?></div>
<?php endif ?>



<script>
var tabs = ['week', 'month', 'alltime'<?php if (!empty($boards['Selected Month'])): ?>, 'custom'<?php endif ?>];
function showTab(tab) {
    tabs.forEach(function(t) {
        var board = document.getElementById('board-' + t);
        var btn   = document.getElementById('tab-' + t);
        if (board) board.classList.toggle('hidden', t !== tab);
        if (btn) btn.className = 'px-4 py-2 text-sm font-semibold rounded-lg transition-all ' +
            (t === tab
                ? (t === 'custom' ? 'bg-indigo-600 text-white' : 'bg-blue-600 text-white')
                : 'text-slate-600 hover:bg-slate-200');
    });
}
<?php if (!empty($boards['Selected Month'])): ?>
// Auto-show custom tab when filter is active
window.addEventListener('DOMContentLoaded', function() { showTab('custom'); });
<?php endif ?>
</script>

