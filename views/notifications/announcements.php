<h1 class="text-2xl font-bold mb-6">Announcements</h1>
<div class="max-w-2xl bg-white rounded-2xl border border-slate-200 p-6 mb-6">
    <h2 class="font-semibold mb-4">Post New Announcement</h2>
    <form method="POST" class="space-y-4"><?= csrf_field() ?>
        <textarea name="message" rows="2" required placeholder="e.g. MTN bundles may be delayed today."
            class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 text-sm resize-none"></textarea>
        <div class="grid grid-cols-2 gap-4">
            <select name="type" class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm outline-none">
                <option value="info">Info</option>
                <option value="warning">Warning</option>
                <option value="success">Success</option>
                <option value="error">Error</option>
            </select>
            <input type="datetime-local" name="expires" placeholder="Expires (optional)"
                class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm outline-none">
        </div>
        <button type="submit" onclick="setButtonLoading(this)" class="px-6 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl">Post</button>
    </form>
</div>
<div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 border-b border-slate-200">
            <tr>
                <th class="text-left px-4 py-3 font-semibold text-slate-600">Message</th>
                <th class="text-left px-4 py-3 font-semibold text-slate-600">Type</th>
                <th class="text-left px-4 py-3 font-semibold text-slate-600">Status</th>
                <th class="text-left px-4 py-3 font-semibold text-slate-600">Expires</th>
                <th class="text-left px-4 py-3 font-semibold text-slate-600">Actions</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <?php foreach ($announcements as $a): ?>
            <tr class="hover:bg-slate-50">
                <td class="px-4 py-3 text-slate-700 max-w-xs"><?= e($a['message']) ?></td>
                <td class="px-4 py-3">
                    <span class="text-[10px] font-bold uppercase px-2 py-1 rounded-full
                        <?php if ($a['type'] === 'warning'): ?>bg-amber-100 text-amber-600
                        <?php elseif ($a['type'] === 'error'): ?>bg-red-100 text-red-600
                        <?php elseif ($a['type'] === 'completed'): ?>bg-green-100 text-green-600
                        <?php else: ?>bg-blue-100 text-blue-600<?php endif ?>">
                        <?= e($a['type']) ?>
                    </span>
                </td>
                <td class="px-4 py-3">
                    <span class="text-[10px] font-bold uppercase px-2 py-1 rounded-full
                        <?php if ($a['is_active']): ?>bg-green-100 text-green-600<?php else: ?>bg-slate-100 text-slate-500<?php endif ?>">
                        <?= $a['is_active'] ? 'Active' : 'Off' ?>
                    </span>
                </td>
                <td class="px-4 py-3 text-xs text-slate-400"><?= e($a['expires_at'] ? dt($a['expires_at'], 'd M H:i') : '?') ?></td>
                <td class="px-4 py-3 flex space-x-2">
                    <form method="POST" action="/admin/announcements/<?= e($a['id']) ?>/toggle"><?= csrf_field() ?>
                        <button class="px-3 py-1 text-xs font-semibold rounded-lg border
                            <?php if ($a['is_active']): ?>bg-slate-50 text-slate-600 border-slate-200<?php else: ?>bg-green-50 text-green-600 border-green-200<?php endif ?>">
                            <?= $a['is_active'] ? 'Disable' : 'Enable' ?>
                        </button>
                    </form>
                    <form method="POST" action="/admin/announcements/<?= e($a['id']) ?>/delete"
                          onsubmit="return confirm('Delete this announcement?')"><?= csrf_field() ?>
                        <button onclick="setButtonLoading(this)" class="px-3 py-1 text-xs font-semibold rounded-lg bg-red-50 text-red-600 border border-red-200">Delete</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; if (!$announcements): ?>
            <tr><td colspan="5" class="px-6 py-10 text-center text-slate-400">No announcements yet</td></tr>
            <?php endif ?>
        </tbody>
    </table>
</div>

