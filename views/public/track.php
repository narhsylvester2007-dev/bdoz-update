<div class="min-h-screen flex items-center justify-center px-4 py-12">
<div class="w-full max-w-md">
    <div class="text-center mb-8">
        <img src="<?= e(setting('brand_logo_url') ?: '/static/logo.png') ?>?v=2" alt="<?= e(setting('brand_name')) ?>" class="h-14 w-auto mx-auto mb-4">
        <h1 class="text-2xl font-bold">Track Your Order</h1>
        <p class="text-slate-500 text-sm mt-1">Enter your reference ID or phone number</p>
    </div>

    <!-- Track by reference -->
    <div class="glass-card rounded-2xl p-6 mb-4">
        <form method="POST" class="space-y-4"><?= csrf_field() ?>
            <div>
                <label class="block text-sm font-semibold text-slate-700 mb-2">Order Reference ID</label>
                <input type="text" name="reference" value="<?= e($ref) ?>" required
                    placeholder="e.g. PB_ABC123XYZ"
                    class="glass-input w-full px-4 py-3 rounded-xl transition-all">
                <p class="text-xs text-slate-400 mt-1">You received this ID after placing your order</p>
            </div>
            <button type="submit" class="glass-btn ripple w-full text-white font-bold py-3 rounded-xl">
                Track Order
            </button>
        </form>
    </div>

    <!-- Track by phone number -->
    <div class="glass-card rounded-2xl p-6 mb-4">
        <h2 class="font-semibold text-sm mb-3">📱 Order History by Phone Number</h2>
        <form method="GET" class="flex gap-2">
            <input type="tel" name="phone" value="<?= e($phone) ?>" placeholder="e.g. 0241234567"
                class="flex-1 glass-input px-4 py-3 rounded-xl transition-all text-sm">
            <button type="submit" class="px-4 py-3 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700">
                Search
            </button>
        </form>
        <?php if ($phone && $orders_by_phone): ?>
        <div class="mt-4 space-y-2">
            <?php foreach ($orders_by_phone as $o): ?>
            <div class="flex items-center justify-between p-3 bg-slate-50 rounded-xl border border-slate-100">
                <div>
                    <p class="text-sm font-semibold"><?= e($o['network']) ?> <?= e($o['volume']) ?> → <?= e($o['recipient']) ?></p>
                    <p class="text-xs text-slate-400"><?= e($o['reference']) ?> · <?= e(dt($o['created_at'], 'd M Y H:i')) ?></p>
                </div>
                <span class="text-[10px] font-bold uppercase px-2 py-1 rounded-full ml-2 shrink-0
                    <?php if ($o['status'] === 'completed'): ?>bg-green-100 text-green-600
                    <?php elseif ($o['status'] === 'failed'): ?>bg-red-100 text-red-600
                    <?php elseif ($o['status'] === 'on_hold'): ?>bg-yellow-100 text-yellow-700
                    <?php elseif ($o['status'] === 'processing'): ?>bg-blue-100 text-blue-600
                    <?php else: ?>bg-amber-100 text-amber-600<?php endif ?>">
                    <?php if ($o['status'] === 'on_hold'): ?>On Hold<?php else: ?><?= e(str_replace('_', ' ', $o['status'])) ?><?php endif ?>
                </span>
            </div>
            <?php endforeach ?>
        </div>
        <?php elseif ($phone): ?>
        <p class="text-xs text-slate-400 mt-3 text-center">No orders found for <?= e($phone) ?></p>
        <?php endif ?>
    </div>

    <?php if ($result === 'not_found'): ?>
    <div class="p-4 bg-red-50 border border-red-200 rounded-2xl text-center">
        <p class="text-red-600 font-semibold text-sm">❌ Order not found</p>
        <p class="text-red-500 text-xs mt-1">Please check your reference ID and try again</p>
    </div>

    <?php elseif (is_array($result)): ?>
    <div class="glass-card rounded-2xl p-6">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-bold text-lg">Order Details</h2>
            <span class="text-xs font-bold uppercase px-3 py-1.5 rounded-full
                <?php if ($result['status'] === 'completed'): ?>bg-green-100 text-green-600
                <?php elseif ($result['status'] === 'failed'): ?>bg-red-100 text-red-600
                <?php elseif ($result['status'] === 'on_hold'): ?>bg-yellow-100 text-yellow-700
                <?php else: ?>bg-amber-100 text-amber-600<?php endif ?>">
                <?php if ($result['status'] === 'on_hold'): ?>On Hold<?php else: ?><?= e(str_replace('_', ' ', $result['status'])) ?><?php endif ?>
            </span>
        </div>
        <div class="space-y-3 text-sm">
            <div class="flex justify-between py-2 border-b border-slate-100">
                <span class="text-slate-500">Reference</span>
                <span class="font-mono font-semibold text-xs"><?= e($result['reference']) ?></span>
            </div>
            <?php if ($result['network'] !== 'TOPUP'): ?>
            <div class="flex justify-between py-2 border-b border-slate-100">
                <span class="text-slate-500">Network</span>
                <span class="font-semibold"><?= e($result['network']) ?></span>
            </div>
            <div class="flex justify-between py-2 border-b border-slate-100">
                <span class="text-slate-500">Bundle</span>
                <span class="font-semibold"><?= e($result['volume']) ?></span>
            </div>
            <div class="flex justify-between py-2 border-b border-slate-100">
                <span class="text-slate-500">Recipient</span>
                <span class="font-semibold"><?= e($result['recipient']) ?></span>
            </div>
            <?php endif ?>
            <div class="flex justify-between py-2 border-b border-slate-100">
                <span class="text-slate-500">Amount</span>
                <span class="font-bold text-green-600">GH₵<?= e(number_format((float)$result['amount'],2,'.','')) ?></span>
            </div>
            <div class="flex justify-between py-2">
                <span class="text-slate-500">Date</span>
                <span class="text-slate-600"><?= e(dt($result['created_at'], 'd M Y H:i')) ?></span>
            </div>
        </div>
        <?php if ($result['network'] !== 'TOPUP'): ?>
        <?php if ($delivery_sync_warning): ?><p role="status" class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800"><?= e($delivery_sync_warning) ?></p><?php endif ?>
        <div class="mt-5 rounded-xl border border-slate-200 bg-white/70 p-4">
            <h3 class="font-bold text-sm mb-4">Delivery timeline</h3>
            <ol class="relative ml-1 border-l-2 border-slate-200 pl-5 space-y-4">
                <li class="relative">
                    <span class="absolute -left-[27px] top-1 h-3 w-3 rounded-full bg-blue-500 ring-4 ring-white"></span>
                    <p class="text-xs font-bold text-slate-700">Order received</p>
                    <p class="text-xs text-slate-500 mt-1">Order submitted to <?= e(setting('brand_short')) ?>.</p>
                    <time class="text-[10px] text-slate-400"><?= e(dt($result['created_at'], 'd M Y H:i')) ?></time>
                </li>
                <?php foreach ($delivery_events as $event): ?>
                <li class="relative">
                    <span class="absolute -left-[27px] top-1 h-3 w-3 rounded-full <?php if ($event['status'] === 'completed'): ?>bg-green-500<?php elseif (in_array($event['status'], ['failed','refunded'], true)): ?>bg-red-500<?php elseif ($event['status'] === 'on_hold'): ?>bg-yellow-500<?php else: ?>bg-blue-500<?php endif ?> ring-4 ring-white"></span>
                    <p class="text-xs font-bold text-slate-700"><?= e(ucwords(str_replace('_', ' ', $event['status']))) ?></p>
                    <p class="text-xs text-slate-500 mt-1"><?= e($event['message']) ?></p>
                    <time class="text-[10px] text-slate-400" datetime="<?= e($event['created_at']) ?>"><?= e(dt($event['created_at'], 'd M Y H:i')) ?></time>
                </li>
                <?php endforeach; if (!$delivery_events): ?>
                <li class="relative">
                    <span class="absolute -left-[27px] top-1 h-3 w-3 rounded-full bg-blue-500 ring-4 ring-white"></span>
                    <p class="text-xs font-bold text-slate-700"><?= e(ucwords(str_replace('_', ' ', $result['status']))) ?></p>
                    <p class="text-xs text-slate-500 mt-1">Current recorded order status.</p>
                </li>
                <?php endif ?>
            </ol>
        </div>
        <?php endif ?>
        <?php if ($result['status'] === 'completed'): ?>
        <div class="mt-4 p-3 bg-green-50 border border-green-200 rounded-xl text-center">
            <p class="text-green-700 font-semibold text-sm">✅ Data delivered successfully!</p>
        </div>
        <?php elseif (in_array($result['status'], ['pending','processing','on_hold'], true)): ?>
        <div class="mt-4 p-3 bg-amber-50 border border-amber-200 rounded-xl text-center">
            <p class="text-amber-700 font-semibold text-sm">⏳ Order is being processed...</p>
            <form method="POST" class="mt-2"><?= csrf_field() ?>
                <input type="hidden" name="reference" value="<?= e($ref) ?>">
                <button type="submit" class="text-xs text-amber-600 hover:underline font-semibold">Refresh Status</button>
            </form>
        </div>
        <?php elseif ($result['status'] === 'on_hold'): ?>
        <div class="mt-4 p-3 bg-yellow-50 border border-yellow-200 rounded-xl text-center">
            <p class="text-yellow-800 font-semibold text-sm">Your number is waiting to be verified by the provider.</p>
            <p class="text-yellow-700 text-xs mt-1">We'll update your order status when the provider responds.</p>
            <form method="POST" class="mt-2"><?= csrf_field() ?>
                <input type="hidden" name="reference" value="<?= e($ref) ?>">
                <button type="submit" class="text-xs text-yellow-700 hover:underline font-semibold">Refresh Status</button>
            </form>
        </div>
        <?php endif ?>
    </div>
    <?php endif ?>

    <p class="text-center text-xs text-slate-400 mt-6">
        <a href="/login" class="hover:text-blue-600">← Back to Login</a>
    </p>
</div>
</div>

