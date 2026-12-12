<h1 class="text-2xl font-bold mb-6">Revenue Analytics</h1>
<div class="flex flex-wrap gap-3 mb-4">
    <form method="POST" action="/admin/send-weekly-report"><?= csrf_field() ?>
        <button type="submit" onclick="setButtonLoading(this)" class="inline-flex items-center space-x-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl transition-all">
            <i data-lucide="mail" class="w-4 h-4"></i>
            <span>Send Weekly Report</span>
        </button>
    </form>

    <!-- Monthly Report -->
    <form method="POST" action="/admin/send-monthly-report" class="flex items-center gap-2"><?= csrf_field() ?>
        <select name="month" class="border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
            <?php for ($m=1;$m<=12;$m++): $name=gmdate('F',mktime(0,0,0,$m,1,2000)); ?>
            <option value="<?= e($m) ?>" <?php if ($m === (int)gmdate('n')): ?>selected<?php endif ?>><?= e($name) ?></option>
            <?php endfor ?>
        </select>
        <select name="year" class="border border-slate-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
            <?php for ($y=(int)gmdate('Y'); $y>2024; $y--): ?>
            <option value="<?= e($y) ?>" <?php if ($y === (int)gmdate('Y')): ?>selected<?php endif ?>><?= e($y) ?></option>
            <?php endfor ?>
        </select>
        <button type="submit" onclick="setButtonLoading(this)" class="inline-flex items-center space-x-2 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold rounded-xl transition-all">
            <i data-lucide="file-text" class="w-4 h-4"></i>
            <span>Send Monthly Report</span>
        </button>
    </form>
</div>

<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-8">
    <div class="bg-white rounded-2xl border border-slate-200 p-5">
        <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider mb-1">Revenue (7d)</p>
        <p class="text-2xl font-bold text-slate-900">GH₵<?= e(number_format((float)($week['revenue']),2,'.','')) ?></p>
        <p class="text-xs text-slate-400 mt-1">Profit: GH₵<?= e(number_format((float)($week['revenue']-$week['cost']),2,'.','')) ?></p>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-5">
        <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider mb-1">Cost (7d)</p>
        <p class="text-2xl font-bold text-slate-900">GH₵<?= e(number_format((float)($week['cost']),2,'.','')) ?></p>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-5">
        <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider mb-1">Revenue (30d)</p>
        <p class="text-2xl font-bold text-slate-900">GH₵<?= e(number_format((float)($month['revenue']),2,'.','')) ?></p>
        <p class="text-xs text-slate-400 mt-1">Profit: GH₵<?= e(number_format((float)($month['revenue']-$month['cost']),2,'.','')) ?></p>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-5">
        <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider mb-1">Cost (30d)</p>
        <p class="text-2xl font-bold text-slate-900">GH₵<?= e(number_format((float)($month['cost']),2,'.','')) ?></p>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
    <div class="bg-white rounded-2xl border border-slate-200 p-6">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-bold">Revenue vs Cost</h2>
            <div class="flex space-x-1">
                <button onclick="loadAnalyticsChart(7)" id="abtn7" class="a-range-btn px-3 py-1 text-xs font-semibold rounded-lg bg-blue-600 text-white">7d</button>
                <button onclick="loadAnalyticsChart(30)" id="abtn30" class="a-range-btn px-3 py-1 text-xs font-semibold rounded-lg bg-slate-100 text-slate-600">30d</button>
            </div>
        </div>
        <canvas id="analyticsChart" height="120"></canvas>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-6">
        <h2 class="font-bold mb-4">Top Networks</h2>
        <div class="space-y-3">
            <?php foreach ($networks as $net): ?>
            <div class="flex items-center justify-between">
                <div class="flex items-center space-x-3">
                    <span class="w-8 h-8 rounded-lg flex items-center justify-center text-xs font-bold text-white
                        <?php if ($net['network'] === 'MTN'): ?>bg-yellow-500<?php elseif ($net['network'] === 'AT'): ?>bg-red-500<?php else: ?>bg-purple-500<?php endif ?>">
                        <?= e($net['network']) ?>
                    </span>
                    <span class="text-sm font-semibold text-slate-700"><?= e($net['cnt']) ?> orders</span>
                </div>
                <span class="text-sm font-bold text-green-600">GH₵<?= e(number_format((float)($net['rev']),2,'.','')) ?></span>
            </div>
            <?php endforeach ?>
        </div>
    </div>
</div>

<div class="bg-white rounded-2xl border border-slate-200 p-6">
    <h2 class="font-bold mb-4">Top Agents by Sales</h2>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-200">
                <tr>
                    <th class="text-left px-4 py-3 font-semibold text-slate-600">#</th>
                    <th class="text-left px-4 py-3 font-semibold text-slate-600">Agent</th>
                    <th class="text-left px-4 py-3 font-semibold text-slate-600">Sales</th>
                    <th class="text-left px-4 py-3 font-semibold text-slate-600">Earnings</th>
                    <th class="text-left px-4 py-3 font-semibold text-slate-600">Orders</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($agents as $i=>$agent): ?>
                <tr class="hover:bg-slate-50">
                    <td class="px-4 py-3 text-slate-400 font-bold"><?= e($i+1) ?></td>
                    <td class="px-4 py-3 font-semibold text-slate-700"><?= e($agent['username']) ?></td>
                    <td class="px-4 py-3 font-bold text-slate-800">GH₵<?= e(number_format((float)($agent['total']),2,'.','')) ?></td>
                    <td class="px-4 py-3 font-semibold text-green-600">GH₵<?= e(number_format((float)($agent['earnings']),2,'.','')) ?></td>
                    <td class="px-4 py-3 text-slate-500"><?= e($agent['orders']) ?></td>
                </tr>
                <?php endforeach; if (!$agents): ?>
                <tr><td colspan="5" class="px-6 py-8 text-center text-slate-400">No data yet</td></tr>
                <?php endif ?>
            </tbody>
        </table>
    </div>
</div>


<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
let analyticsChart = null;
function loadAnalyticsChart(days) {
    document.querySelectorAll('.a-range-btn').forEach(b => {
        b.className = 'a-range-btn px-3 py-1 text-xs font-semibold rounded-lg bg-slate-100 text-slate-600';
    });
    var btn = document.getElementById('abtn' + days);
    if (btn) btn.className = 'a-range-btn px-3 py-1 text-xs font-semibold rounded-lg bg-blue-600 text-white';
    fetch('/admin/analytics/chart?days=' + days)
        .then(r => r.json())
        .then(data => {
            var ctx = document.getElementById('analyticsChart').getContext('2d');
            if (analyticsChart) analyticsChart.destroy();
            analyticsChart = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: data.labels.map(d => { var p = d.split('-'); return p[2]+'/'+p[1]; }),
                    datasets: [
                        { label: 'Revenue', data: data.revenues, backgroundColor: 'rgba(37,99,235,0.7)', borderRadius: 4 },
                        { label: 'Cost',    data: data.costs,    backgroundColor: 'rgba(239,68,68,0.5)',  borderRadius: 4 }
                    ]
                },
                options: {
                    responsive: true,
                    plugins: { legend: { position: 'top' } },
                    scales: {
                        y: { beginAtZero: true, ticks: { callback: v => 'GH₵' + v } },
                        x: { ticks: { maxTicksLimit: 10 } }
                    }
                }
            });
        });
}
loadAnalyticsChart(7);
</script>

