<div class="space-y-5">
  <div><h1 class="text-2xl font-bold">Order Health &amp; Lookup</h1><p class="text-slate-500">View stored statuses for data orders and storefront orders. Top-ups are excluded.</p></div>
  <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
    <?php foreach (['pending','processing','completed','failed'] as $status): ?>
      <div class="bg-white rounded-2xl p-4"><p class="text-sm capitalize"><?= e($status) ?></p><strong class="text-2xl"><?= e($counts[$status] ?? 0) ?></strong></div>
    <?php endforeach ?>
  </div>
  <form method="get" class="bg-white rounded-2xl p-5 flex flex-wrap gap-3">
    <label for="order-search" class="sr-only">Reference or recipient number</label><input id="order-search" name="q" value="<?= e($search) ?>" maxlength="100" placeholder="Reference or recipient number" class="flex-1 p-3" required>
    <button class="bg-blue-600 text-white rounded-xl px-5 py-3 font-semibold">Search</button>
  </form>
  <?php if ($search !== ''): ?>
  <div class="bg-white rounded-2xl p-5 overflow-x-auto">
    <h2 class="font-bold mb-3">Search results</h2>
    <?php if (!$results): ?><p>No orders found.</p><?php else: ?>
    <table class="w-full text-sm"><thead><tr><th>Reference</th><th>Type</th><th>Recipient</th><th>Bundle</th><th>Status</th><th>Provider</th><th>Created (UTC)</th></tr></thead><tbody>
      <?php foreach ($results as $row): ?><tr><?php foreach ([$row['reference'],$row['kind'],$row['recipient'],$row['network'].' '.$row['volume'],$row['status'],$row['provider'] ?: '—',$row['created_at']] as $value): ?><td class="p-2"><?= e($value) ?></td><?php endforeach ?></tr><?php endforeach ?>
    </tbody></table>
    <p class="text-sm text-slate-500 mt-3">Up to 25 matches per order type. Statuses are stored values, not a live provider check.</p>
    <?php endif ?>
  </div><?php endif ?>
</div>
