<?php
$daily_status = [];
$totals = array_fill_keys($statuses, 0);
foreach ($daily as $day => $counts) {
    $daily_status[] = ['day' => $day] + $counts + ['total' => array_sum($counts)];
    foreach ($statuses as $status) $totals[$status] += $counts[$status];
}
$totals['total'] = array_sum($totals);
?>
<div class="flex items-center justify-between mb-6 flex-wrap gap-3">
    <div>
        <h1 class="text-2xl font-bold">Order Status Dashboard</h1>
        <p class="text-slate-500 text-sm mt-1">Daily breakdown of all order statuses</p>
    </div>
    <!-- Range selector -->
    <div class="flex items-center space-x-2">
        <?php foreach ([7=>'7 days',14=>'14 days',30=>'30 days',60=>'60 days'] as $d=>$label): ?>
        <a href="/admin/order-status-dashboard?days=<?= e($d) ?>"
            class="px-3 py-1.5 text-xs font-semibold rounded-lg transition-all
            <?php if ($days === $d): ?>bg-blue-600 text-white<?php else: ?>bg-slate-100 text-slate-600 hover:bg-slate-200<?php endif ?>">
            <?= e($label) ?>
        </a>
        <?php endforeach ?>
    </div>
</div>

<!-- Summary cards -->
<div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3 mb-8">
    <div class="bg-purple-50 border border-purple-200 rounded-2xl p-4 text-center">
        <p class="text-[10px] font-bold uppercase tracking-wide text-purple-500 mb-1">Awaiting Payment</p>
        <p class="text-2xl font-bold text-purple-700"><?= e($totals['awaiting_payment']) ?></p>
    </div>
    <div class="bg-yellow-50 border border-yellow-200 rounded-2xl p-4 text-center">
        <p class="text-[10px] font-bold uppercase tracking-wide text-yellow-600 mb-1">On Hold</p>
        <p class="text-2xl font-bold text-yellow-700"><?= e($totals['on_hold']) ?></p>
    </div>
    <div class="bg-amber-50 border border-amber-200 rounded-2xl p-4 text-center">
        <p class="text-[10px] font-bold uppercase tracking-wide text-amber-500 mb-1">Pending</p>
        <p class="text-2xl font-bold text-amber-700"><?= e($totals['pending']) ?></p>
    </div>
    <div class="bg-blue-50 border border-blue-200 rounded-2xl p-4 text-center">
        <p class="text-[10px] font-bold uppercase tracking-wide text-blue-500 mb-1">Processing</p>
        <p class="text-2xl font-bold text-blue-700"><?= e($totals['processing']) ?></p>
    </div>
    <div class="bg-green-50 border border-green-200 rounded-2xl p-4 text-center">
        <p class="text-[10px] font-bold uppercase tracking-wide text-green-500 mb-1">Completed</p>
        <p class="text-2xl font-bold text-green-700"><?= e($totals['completed']) ?></p>
    </div>
    <div class="bg-red-50 border border-red-200 rounded-2xl p-4 text-center">
        <p class="text-[10px] font-bold uppercase tracking-wide text-red-500 mb-1">Failed</p>
        <p class="text-2xl font-bold text-red-700"><?= e($totals['failed']) ?></p>
    </div>
</div>

<!-- Stacked bar chart -->
<div class="bg-white rounded-2xl border border-slate-200 p-6 mb-6">
    <h2 class="font-bold mb-4">Orders by Status — Last <?= e($days) ?> Days</h2>
    <canvas id="statusChart" height="90"></canvas>
</div>

<!-- Daily table -->
<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 border-b border-slate-200">
            <tr>
                <th class="text-left px-4 py-3 font-semibold text-slate-600">Date</th>
                <th class="text-center px-4 py-3 font-semibold text-purple-600">Awaiting</th>
                <th class="text-center px-4 py-3 font-semibold text-yellow-700">On Hold</th>
                <th class="text-center px-4 py-3 font-semibold text-amber-600">Pending</th>
                <th class="text-center px-4 py-3 font-semibold text-blue-600">Processing</th>
                <th class="text-center px-4 py-3 font-semibold text-green-600">Completed</th>
                <th class="text-center px-4 py-3 font-semibold text-red-600">Failed</th>
                <th class="text-center px-4 py-3 font-semibold text-slate-600">Total</th>
                <th class="px-4 py-3 font-semibold text-slate-600">Breakdown</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <?php foreach (array_reverse($daily_status) as $row): ?>
            <?php if ($row['total'] > 0): ?>
            <tr class="hover:bg-slate-50">
                <td class="px-4 py-3 font-semibold text-slate-700 whitespace-nowrap">
                    <?= e(str_replace('-', '/', $row['day'])) ?>
                </td>
                <td class="px-4 py-3 text-center">
                    <?php if ($row['awaiting_payment'] > 0): ?>
                    <span class="inline-block min-w-[28px] text-center text-xs font-bold px-2 py-1 rounded-full bg-purple-100 text-purple-700"><?= e($row['awaiting_payment']) ?></span>
                    <?php else: ?><span class="text-slate-300">—</span><?php endif ?>
                </td>
                <td class="px-4 py-3 text-center">
                    <?php if ($row['on_hold'] > 0): ?>
                    <span class="inline-block min-w-[28px] text-center text-xs font-bold px-2 py-1 rounded-full bg-yellow-100 text-yellow-700"><?= e($row['on_hold']) ?></span>
                    <?php else: ?><span class="text-slate-300">—</span><?php endif ?>
                </td>
                <td class="px-4 py-3 text-center">
                    <?php if ($row['pending'] > 0): ?>
                    <span class="inline-block min-w-[28px] text-center text-xs font-bold px-2 py-1 rounded-full bg-amber-100 text-amber-700"><?= e($row['pending']) ?></span>
                    <?php else: ?><span class="text-slate-300">—</span><?php endif ?>
                </td>
                <td class="px-4 py-3 text-center">
                    <?php if ($row['processing'] > 0): ?>
                    <span class="inline-block min-w-[28px] text-center text-xs font-bold px-2 py-1 rounded-full bg-blue-100 text-blue-700"><?= e($row['processing']) ?></span>
                    <?php else: ?><span class="text-slate-300">—</span><?php endif ?>
                </td>
                <td class="px-4 py-3 text-center">
                    <?php if ($row['completed'] > 0): ?>
                    <span class="inline-block min-w-[28px] text-center text-xs font-bold px-2 py-1 rounded-full bg-green-100 text-green-700"><?= e($row['completed']) ?></span>
                    <?php else: ?><span class="text-slate-300">—</span><?php endif ?>
                </td>
                <td class="px-4 py-3 text-center">
                    <?php if ($row['failed'] > 0): ?>
                    <span class="inline-block min-w-[28px] text-center text-xs font-bold px-2 py-1 rounded-full bg-red-100 text-red-700"><?= e($row['failed']) ?></span>
                    <?php else: ?><span class="text-slate-300">—</span><?php endif ?>
                </td>
                <td class="px-4 py-3 text-center font-bold text-slate-700"><?= e($row['total']) ?></td>
                <td class="px-4 py-3 min-w-[140px]">
                    <?php if ($row['total'] > 0): ?>
                    <div class="flex h-3 rounded-full overflow-hidden w-full bg-slate-100">
                        <?php if ($row['awaiting_payment'] > 0): ?>
                        <div class="bg-purple-400" style="width:<?= e(round($row['awaiting_payment'] / $row['total'] * 100,1)) ?>%" title="Awaiting: <?= e($row['awaiting_payment']) ?>"></div>
                        <?php endif ?>
                        <?php if ($row['on_hold'] > 0): ?>
                        <div class="bg-yellow-400" style="width:<?= e(round($row['on_hold'] / $row['total'] * 100,1)) ?>%" title="On Hold: <?= e($row['on_hold']) ?>"></div>
                        <?php endif ?>
                        <?php if ($row['pending'] > 0): ?>
                        <div class="bg-amber-400" style="width:<?= e(round($row['pending'] / $row['total'] * 100,1)) ?>%" title="Pending: <?= e($row['pending']) ?>"></div>
                        <?php endif ?>
                        <?php if ($row['processing'] > 0): ?>
                        <div class="bg-blue-400" style="width:<?= e(round($row['processing'] / $row['total'] * 100,1)) ?>%" title="Processing: <?= e($row['processing']) ?>"></div>
                        <?php endif ?>
                        <?php if ($row['completed'] > 0): ?>
                        <div class="bg-green-400" style="width:<?= e(round($row['completed'] / $row['total'] * 100,1)) ?>%" title="Completed: <?= e($row['completed']) ?>"></div>
                        <?php endif ?>
                        <?php if ($row['failed'] > 0): ?>
                        <div class="bg-red-400" style="width:<?= e(round($row['failed'] / $row['total'] * 100,1)) ?>%" title="Failed: <?= e($row['failed']) ?>"></div>
                        <?php endif ?>
                    </div>
                    <?php endif ?>
                </td>
            </tr>
            <?php endif ?>
            <?php endforeach; if (!$daily_status): ?>
            <tr><td colspan="9" class="px-6 py-12 text-center text-slate-400">No orders in this period</td></tr>
            <?php endif ?>
        </tbody>
        <!-- Totals footer -->
        <tfoot class="bg-slate-50 border-t-2 border-slate-200">
            <tr>
                <td class="px-4 py-3 font-bold text-slate-700">Total (<?= e($days) ?>d)</td>
                <td class="px-4 py-3 text-center font-bold text-purple-700"><?= e($totals['awaiting_payment']) ?></td>
                <td class="px-4 py-3 text-center font-bold text-yellow-700"><?= e($totals['on_hold']) ?></td>
                <td class="px-4 py-3 text-center font-bold text-amber-700"><?= e($totals['pending']) ?></td>
                <td class="px-4 py-3 text-center font-bold text-blue-700"><?= e($totals['processing']) ?></td>
                <td class="px-4 py-3 text-center font-bold text-green-700"><?= e($totals['completed']) ?></td>
                <td class="px-4 py-3 text-center font-bold text-red-700"><?= e($totals['failed']) ?></td>
                <td class="px-4 py-3 text-center font-bold text-slate-800"><?= e($totals['total']) ?></td>
                <td class="px-4 py-3">
                    <?php if ($totals['total'] > 0): ?>
                    <div class="flex h-3 rounded-full overflow-hidden w-full bg-slate-100">
                        <?php if ($totals['awaiting_payment'] > 0): ?><div class="bg-purple-400" style="width:<?= e(round($totals['awaiting_payment'] / $totals['total'] * 100,1)) ?>%"></div><?php endif ?>
                        <?php if ($totals['on_hold'] > 0): ?><div class="bg-yellow-400" style="width:<?= e(round($totals['on_hold'] / $totals['total'] * 100,1)) ?>%"></div><?php endif ?>
                        <?php if ($totals['pending'] > 0): ?><div class="bg-amber-400" style="width:<?= e(round($totals['pending'] / $totals['total'] * 100,1)) ?>%"></div><?php endif ?>
                        <?php if ($totals['processing'] > 0): ?><div class="bg-blue-400" style="width:<?= e(round($totals['processing'] / $totals['total'] * 100,1)) ?>%"></div><?php endif ?>
                        <?php if ($totals['completed'] > 0): ?><div class="bg-green-400" style="width:<?= e(round($totals['completed'] / $totals['total'] * 100,1)) ?>%"></div><?php endif ?>
                        <?php if ($totals['failed'] > 0): ?><div class="bg-red-400" style="width:<?= e(round($totals['failed'] / $totals['total'] * 100,1)) ?>%"></div><?php endif ?>
                    </div>
                    <?php endif ?>
                </td>
            </tr>
        </tfoot>
    </table>
</div>



<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
const DAILY = <?= json_encode($daily_status, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;

(function buildChart() {
    const labels    = DAILY.map(d => { var p = d.day.split('-'); return p[2]+'/'+p[1]; });
    const awaiting  = DAILY.map(d => d.awaiting_payment);
    const onHold    = DAILY.map(d => d.on_hold);
    const pending   = DAILY.map(d => d.pending);
    const processing= DAILY.map(d => d.processing);
    const completed = DAILY.map(d => d.completed);
    const failed    = DAILY.map(d => d.failed);

    new Chart(document.getElementById('statusChart').getContext('2d'), {
        type: 'bar',
        data: {
            labels,
            datasets: [
                { label: 'Awaiting Payment', data: awaiting,   backgroundColor: 'rgba(168,85,247,0.75)',  borderRadius: 2 },
                { label: 'On Hold',          data: onHold,     backgroundColor: 'rgba(234,179,8,0.75)',   borderRadius: 2 },
                { label: 'Pending',          data: pending,    backgroundColor: 'rgba(245,158,11,0.75)',  borderRadius: 2 },
                { label: 'Processing',       data: processing, backgroundColor: 'rgba(59,130,246,0.75)',  borderRadius: 2 },
                { label: 'Completed',        data: completed,  backgroundColor: 'rgba(34,197,94,0.75)',   borderRadius: 2 },
                { label: 'Failed',           data: failed,     backgroundColor: 'rgba(239,68,68,0.75)',   borderRadius: 2 },
            ]
        },
        options: {
            responsive: true,
            plugins: {
                legend: { position: 'top', labels: { boxWidth: 12, font: { size: 11 } } },
                tooltip: { mode: 'index', intersect: false }
            },
            scales: {
                x: { stacked: true, ticks: { maxTicksLimit: 14 } },
                y: { stacked: true, beginAtZero: true, ticks: { stepSize: 1 } }
            }
        }
    });
})();
</script>

