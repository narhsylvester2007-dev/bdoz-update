<div class="min-h-screen flex items-center justify-center px-4 py-12">
<div class="w-full max-w-md">

    <!-- Success icon -->
    <div class="text-center mb-6">
        <div class="inline-flex items-center justify-center w-20 h-20 bg-green-100 rounded-full mb-4">
            <i data-lucide="check-circle" class="w-10 h-10 text-green-600"></i>
        </div>
        <h1 class="text-2xl font-bold text-slate-900">Order Successful!</h1>
        <p class="text-slate-500 mt-1"><?= e($tx['network']) ?> <?= e($tx['volume']) ?> data sent to <?= e($tx['recipient']) ?></p>
    </div>

    <!-- Order details -->
    <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3 mb-4">
        <div class="flex justify-between text-sm py-2 border-b border-slate-100">
            <span class="text-slate-500">Network</span>
            <span class="font-semibold"><?= e($tx['network']) ?></span>
        </div>
        <div class="flex justify-between text-sm py-2 border-b border-slate-100">
            <span class="text-slate-500">Bundle</span>
            <span class="font-semibold"><?= e($tx['volume']) ?></span>
        </div>
        <div class="flex justify-between text-sm py-2 border-b border-slate-100">
            <span class="text-slate-500">Recipient</span>
            <span class="font-semibold"><?= e($tx['recipient']) ?></span>
        </div>
        <div class="flex justify-between text-sm py-2 border-b border-slate-100">
            <span class="text-slate-500">Amount Paid</span>
            <span class="font-bold text-green-600">GH₵<?= e(number_format((float)$tx['amount'],2,'.','')) ?></span>
        </div>
        <div class="flex justify-between text-sm py-2 border-b border-slate-100">
            <span class="text-slate-500">Status</span>
            <span class="text-[11px] font-bold uppercase px-2 py-1 rounded-full
                <?php if ($tx['status'] === 'completed'): ?>bg-green-100 text-green-600
                <?php elseif ($tx['status'] === 'failed'): ?>bg-red-100 text-red-600
                <?php elseif ($tx['status'] === 'on_hold'): ?>bg-yellow-100 text-yellow-700
                <?php elseif ($tx['status'] === 'processing'): ?>bg-blue-100 text-blue-600
                <?php elseif ($tx['status'] === 'pending'): ?>bg-amber-100 text-amber-600
                <?php elseif ($tx['status'] === 'awaiting_payment'): ?>bg-purple-100 text-purple-600
                <?php else: ?>bg-slate-100 text-slate-500<?php endif ?>">
                <?php if ($tx['status'] === 'awaiting_payment'): ?>Awaiting Payment<?php elseif ($tx['status'] === 'on_hold'): ?>On Hold<?php else: ?><?= e($tx['status']) ?><?php endif ?>
            </span>
        </div>
        <div class="flex justify-between text-sm py-2">
            <span class="text-slate-500">Reference</span>
            <span class="font-mono text-xs font-semibold text-slate-700"><?= e($tx['reference']) ?></span>
        </div>
    </div>

    <!-- Save reference notice -->
    <div class="p-4 bg-blue-50 border border-blue-200 rounded-xl mb-4">
        <p class="text-xs text-blue-700 font-semibold mb-1">📌 Save your reference ID</p>
        <p class="text-xs text-blue-600 mb-2">Use it to track your order status anytime.</p>
        <div class="flex items-center space-x-2">
            <code class="flex-1 bg-white px-3 py-2 rounded-lg text-sm font-mono font-bold text-blue-800 border border-blue-200" id="refCode"><?= e($tx['reference']) ?></code>
            <button onclick="navigator.clipboard.writeText(document.getElementById('refCode').textContent); this.textContent='Copied!'; setTimeout(()=>this.textContent='Copy',2000)"
                class="px-3 py-2 bg-blue-600 text-white text-xs font-semibold rounded-lg hover:bg-blue-700 transition-all shrink-0">
                Copy
            </button>
        </div>
    </div>

    <!-- Action buttons -->
    <div class="flex flex-col space-y-3">
        <a href="/track"
            class="w-full text-center bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 rounded-xl transition-all">
            🔍 Track This Order
        </a>
        <a href="https://wa.me/?text=<?= e(rawurlencode('? I just bought '.$tx['network'].' '.$tx['volume'].' data bundle from '.setting('brand_name').'! Get yours here: '.(empty($_SERVER['HTTPS']) ? 'http://' : 'https://').($_SERVER['HTTP_HOST'] ?? 'localhost').'/buy/'.$seller['username'])) ?>"
            target="_blank"
            class="w-full text-center bg-green-500 hover:bg-green-600 text-white font-bold py-3 rounded-xl transition-all">
            📲 Share on WhatsApp
        </a>
        <a href="<?= $seller['role'] === 'admin' ? '/buy/direct-purchase' : '/buy/'.e(rawurlencode($seller['username'])) ?>"
            class="w-full text-center bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold py-3 rounded-xl transition-all">
            Buy Again
        </a>
    </div>

    <?php if (!empty($seller['phone'])): ?>
    <div class="mt-4 flex items-center justify-center space-x-2 p-3 bg-green-50 border border-green-200 rounded-xl">
        <span class="text-lg">📞</span>
        <div class="text-center">
            <p class="text-xs text-green-600 font-semibold uppercase tracking-wide">Support</p>
            <a href="tel:<?= e($seller['phone']) ?>" class="text-sm font-bold text-green-700 hover:underline"><?= e($seller['phone']) ?></a>
        </div>
    </div>
    <?php endif ?>

</div>
</div>

