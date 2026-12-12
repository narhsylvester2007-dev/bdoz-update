<h1 class="text-2xl font-bold mb-6">Support</h1>
<div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
<div class="glass-card rounded-2xl p-6"><h2 class="font-bold mb-4">Submit a Ticket</h2>
<form method="post" action="/support/new" class="space-y-4"><?= csrf_field() ?>
<div><label class="block text-sm font-semibold text-slate-700 mb-2">Subject</label><input type="text" name="subject" required placeholder="e.g. Order not delivered" class="glass-input w-full px-4 py-3 rounded-xl transition-all"></div>
<div><label class="block text-sm font-semibold text-slate-700 mb-2">Message</label><textarea name="message" rows="4" required placeholder="Describe your issue..." class="glass-input w-full px-4 py-3 rounded-xl transition-all resize-none"></textarea></div>
<button type="submit" class="glass-btn ripple w-full text-white font-bold py-3 rounded-xl">Submit Ticket</button></form></div>
<div class="glass-card rounded-2xl p-6"><h2 class="font-bold mb-4">My Tickets</h2>
<?php if ($tickets): ?><div class="space-y-3"><?php foreach ($tickets as $t): ?>
<a href="/support/<?= e($t['id']) ?>" class="block p-4 bg-slate-50 rounded-xl border border-slate-100 hover:border-blue-200 transition-all"><div class="flex items-center justify-between mb-1"><span class="font-semibold text-sm text-slate-800 truncate"><?= e($t['subject']) ?></span><span class="text-[10px] font-bold uppercase px-2 py-0.5 rounded-full ml-2 shrink-0 <?= $t['status']==='resolved'?'bg-green-100 text-green-600':($t['status']==='in_progress'?'bg-blue-100 text-blue-600':'bg-amber-100 text-amber-600') ?>"><?= e(str_replace('_',' ',$t['status'])) ?></span></div><p class="text-xs text-slate-400"><?= e($t['reply_count']) ?> message<?= (int)$t['reply_count']===1?'':'s' ?> · <?= e(dt($t['updated_at'],'d M Y H:i')) ?></p></a>
<?php endforeach; ?></div><?php else: ?><p class="text-slate-400 text-sm text-center py-8">No tickets yet</p><?php endif; ?></div></div>
