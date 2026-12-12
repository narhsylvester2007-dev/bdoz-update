<h1 class="text-2xl font-bold mb-6">Audit Log</h1>
<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 border-b border-slate-200">
            <tr>
                <th class="text-left px-4 py-3 font-semibold text-slate-600">Date</th>
                <th class="text-left px-4 py-3 font-semibold text-slate-600">Admin</th>
                <th class="text-left px-4 py-3 font-semibold text-slate-600">Action</th>
                <th class="text-left px-4 py-3 font-semibold text-slate-600">Target</th>
                <th class="text-left px-4 py-3 font-semibold text-slate-600">Detail</th>
                <th class="text-left px-4 py-3 font-semibold text-slate-600">IP</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <?php if ($logs): foreach ($logs as $log): ?>
            <tr class="hover:bg-slate-50">
                <td class="px-4 py-3 text-xs text-slate-400 whitespace-nowrap"><?= e(dt($log['created_at'],'d M Y H:i')) ?></td>
                <td class="px-4 py-3 font-semibold text-slate-700"><?= e($log['username'] ?? $log['admin_id']) ?></td>
                <td class="px-4 py-3">
                    <span class="text-[10px] font-bold uppercase px-2 py-1 rounded-full
                        <?php if (str_contains($log['action'],'deactivat') || str_contains($log['action'],'deduct') || str_contains($log['action'],'reject')): ?>bg-red-100 text-red-600
                        <?php elseif (str_contains($log['action'],'approv') || str_contains($log['action'],'topup') || str_contains($log['action'],'activat')): ?>bg-green-100 text-green-600
                        <?php else: ?>bg-blue-100 text-blue-600<?php endif; ?>">
                        <?= e(str_replace('_',' ',$log['action'])) ?>
                    </span>
                </td>
                <td class="px-4 py-3 text-xs text-slate-500 font-mono"><?= e($log['target'] ?: '?') ?></td>
                <td class="px-4 py-3 text-xs text-slate-500"><?= e($log['detail'] ?: '?') ?></td>
                <td class="px-4 py-3 text-xs text-slate-400 font-mono"><?= e($log['ip_address'] ?: '?') ?></td>
            </tr>
            <?php endforeach; else: ?>
            <tr><td colspan="6" class="px-6 py-12 text-center text-slate-400">No audit logs yet</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>
<p class="text-xs text-slate-400 mt-3">Showing last 200 entries</p>

