<h1 class="text-2xl font-bold mb-4">Manage Users</h1>

<!-- Search & Filters -->
<form method="GET" class="flex flex-wrap gap-2 mb-5">
    <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search username or email…"
        class="px-3 py-2 text-sm border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 bg-white w-56">
    <select name="role" class="px-3 py-2 text-sm border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 bg-white">
        <option value="">All Roles</option>
        <option value="agent" <?= $role === 'agent' ? 'selected' : '' ?>>Agent</option>
        <option value="subagent" <?= $role === 'subagent' ? 'selected' : '' ?>>Subagent</option>
    </select>
    <select name="status" class="px-3 py-2 text-sm border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 bg-white">
        <option value="">All Statuses</option>
        <option value="approved" <?= $status === 'approved' ? 'selected' : '' ?>>Approved</option>
        <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Pending</option>
        <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
    </select>
    <button type="submit" onclick="setButtonLoading(this)" class="px-4 py-2 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700">Filter</button>
    <?php if ($search || $role || $status): ?>
    <a href="/admin/users" class="px-4 py-2 bg-slate-100 text-slate-600 text-sm font-semibold rounded-xl hover:bg-slate-200">Clear</a>
    <?php endif; ?>
</form>
<p class="text-xs text-slate-400 mb-4"><?= e(count($users)) ?> user(s) found</p>
<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden table-scroll overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 border-b border-slate-200">
            <tr>
                <th class="text-left px-4 py-3 font-semibold text-slate-600">Username</th>
                <th class="text-left px-4 py-3 font-semibold text-slate-600">Email</th>
                <th class="text-left px-4 py-3 font-semibold text-slate-600">Role</th>
                <th class="text-left px-4 py-3 font-semibold text-slate-600">USSD Code</th>
                <th class="text-left px-4 py-3 font-semibold text-slate-600">Balance</th>
                <th class="text-left px-4 py-3 font-semibold text-slate-600">Wallet</th>
                <th class="text-left px-4 py-3 font-semibold text-slate-600">Actions</th>
                <th class="text-left px-4 py-3 font-semibold text-slate-600">Change Role</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            <?php foreach ($users as $user): ?>
            <?php if ($user['role'] !== 'admin'): ?>
            <tr class="hover:bg-slate-50">
                <td class="px-4 py-3 font-semibold text-slate-800"><?= e($user['username']) ?></td>
                <td class="px-4 py-3 text-slate-500 text-xs"><?= e($user['email']) ?></td>
                <td class="px-4 py-3">
                    <div class="flex flex-col gap-1">
                        <span class="capitalize text-xs font-bold px-2 py-1 rounded-full w-fit
                            <?php if ($user['role'] === 'agent'): ?>bg-blue-100 text-blue-600
                            <?php else: ?>bg-slate-100 text-slate-600<?php endif; ?>">
                            <?= e($user['role']) ?>
                        </span>
                        <?php if (!$user['is_approved']): ?>
                        <span class="text-xs font-bold px-2 py-1 rounded-full bg-amber-100 text-amber-600 w-fit">Pending</span>
                        <?php endif; ?>
                    </div>
                </td>
                <td class="px-4 py-3">
                    <?php if ($user['ussd_code']): ?>
                    <span class="font-black tracking-widest text-indigo-600 bg-indigo-50 px-3 py-1.5 rounded-xl border border-indigo-100 text-sm select-all">
                        <?= e($user['ussd_code']) ?>
                    </span>
                    <?php else: ?>
                    <span class="text-xs text-slate-400">—</span>
                    <?php endif; ?>
                </td>
                <td class="px-4 py-3 font-semibold">
                    <div class="text-xs text-slate-500">Top-up</div>
                    <div>GH₵<?= e(number_format((float)($user['wallet_balance'] ?? 0),2,'.','')) ?></div>
                    <div class="text-xs text-green-600 mt-1">Commission</div>
                    <div class="text-green-700 font-semibold">GH₵<?= e(number_format((float)($user['wallet_commission'] ?? 0),2,'.','')) ?></div>
                </td>

                <!-- Wallet topup inline per user -->
                <td class="px-4 py-3">
                    <form method="POST" action="/admin/topup" class="flex flex-col gap-1"><?= csrf_field() ?>
                        <input type="hidden" name="user_id" value="<?= e($user['id']) ?>">
                        <div class="flex items-center gap-1">
                            <select name="wallet_type" class="px-2 py-1 border border-slate-200 rounded-lg text-xs outline-none focus:ring-1 focus:ring-blue-500 bg-white">
                                <option value="topup">Top-up</option>
                                <option value="commission">Commission</option>
                            </select>
                            <select name="action" class="px-2 py-1 border border-slate-200 rounded-lg text-xs outline-none focus:ring-1 focus:ring-blue-500 bg-white">
                                <option value="topup">Add</option>
                                <option value="deduct">Deduct</option>
                            </select>
                        </div>
                        <div class="flex items-center gap-1">
                            <input type="number" name="amount" step="0.01" min="0.01" placeholder="Amount"
                                class="w-20 px-2 py-1 border border-slate-200 rounded-lg text-xs outline-none focus:ring-1 focus:ring-blue-500">
                            <button type="submit" class="px-2 py-1 bg-blue-600 text-white text-xs font-semibold rounded-lg hover:bg-blue-700">
                                Apply
                            </button>
                        </div>
                    </form>
                </td>

                <!-- Actions -->
                <td class="px-4 py-3">
                    <div class="flex flex-wrap gap-1">
                        <?php if (!$user['is_approved']): ?>
                        <form method="POST" action="/admin/approve/<?= e($user['id']) ?>" class="inline"><?= csrf_field() ?>
                            <button class="px-2 py-1 bg-green-600 text-white text-xs font-semibold rounded-lg hover:bg-green-700" onclick="setButtonLoading(this)">Approve</button>
                        </form>
                        <?php endif; ?>
                        <form method="POST" action="/admin/toggle-active/<?= e($user['id']) ?>" class="inline"><?= csrf_field() ?>
                            <button class="px-2 py-1 text-xs font-semibold rounded-lg border
                                <?php if ($user['is_active']): ?>bg-red-50 text-red-600 border-red-200 hover:bg-red-100
                                <?php else: ?>bg-green-50 text-green-600 border-green-200 hover:bg-green-100<?php endif; ?>" onclick="setButtonLoading(this)">
                                <?= $user['is_active'] ? 'Deactivate' : 'Activate' ?>
                            </button>
                        </form>
                        <form method="POST" action="/admin/reset-password/<?= e($user['id']) ?>" class="inline"
                            onsubmit="return confirm('Reset this password to 0000?')"><?= csrf_field() ?>
                            <button class="px-2 py-1 text-xs font-semibold rounded-lg bg-amber-50 text-amber-600 border border-amber-200 hover:bg-amber-100">
                                Reset PW
                            </button>
                        </form>
                        <form method="POST" action="/admin/delete-user/<?= e($user['id']) ?>" class="inline"
                            onsubmit="return confirm('Permanently delete this user? This cannot be undone.')"><?= csrf_field() ?>
                            <button class="px-2 py-1 text-xs font-semibold rounded-lg bg-red-600 text-white hover:bg-red-700" onclick="setButtonLoading(this)">
                                Delete
                            </button>
                        </form>
                    </div>
                </td>

                <!-- Change Role -->
                <td class="px-4 py-3">
                    <form method="POST" action="/admin/change-role" class="flex items-center gap-1"><?= csrf_field() ?>
                        <input type="hidden" name="user_id" value="<?= e($user['id']) ?>">
                        <select name="role" class="px-2 py-1 border border-slate-200 rounded-lg text-xs outline-none focus:ring-1 focus:ring-blue-500 bg-white">
                            <option value="agent" <?php if ($user['role'] === 'agent'): ?>selected<?php endif; ?>>Agent</option>
                            <option value="subagent" <?= $user['role'] === 'subagent' ? 'selected' : '' ?>>Subagent</option>
                        </select>
                        <button type="submit" class="px-2 py-1 bg-slate-700 text-white text-xs font-semibold rounded-lg hover:bg-slate-900" onclick="setButtonLoading(this)">Set</button>
                    </form>
                </td>
            </tr>
            <?php endif; ?>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

