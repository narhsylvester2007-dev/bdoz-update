<div class="space-y-5">
  <div><h1 class="text-2xl font-bold">Storefront Applications</h1><p class="text-slate-500">Review applications and manage storefront availability.</p><a class="inline-block mt-3 bg-blue-600 text-white rounded-xl px-4 py-2 font-semibold" href="/admin/storefront-preview">Preview storefront designs</a></div>
  <?php if (!$applications): ?><div class="bg-white rounded-2xl p-6">No storefront applications found.</div><?php endif ?>
  <?php foreach ($applications as $app): ?>
    <article class="bg-white rounded-2xl p-6 space-y-3">
      <div><h2 class="text-lg font-bold"><?= e($app['shop_name']) ?> <span class="text-sm font-normal">(<?= e($app['status']) ?><?= $app['shop_status'] ? ' / '.e($app['shop_status']) : '' ?>)</span></h2>
        <p class="text-sm text-slate-500">Owner: <?= e($app['username']) ?> · Subdomain: <?= e($app['requested_subdomain']) ?><?= $app['custom_domain'] ? ' · Domain: '.e($app['custom_domain']) : '' ?></p>
        <p class="text-sm text-slate-500">Contact: <?= e($app['contact_name']) ?> · <?= e($app['contact_email']) ?> · <?= e($app['contact_phone']) ?></p>
        <?php if ($app['business_description']): ?><p><?= e($app['business_description']) ?></p><?php endif ?>
        <?php if ($app['review_reason']): ?><p>Review reason: <?= e($app['review_reason']) ?></p><?php endif ?>
      </div>
      <?php if ($app['status'] === 'pending'): ?>
        <form method="post" class="space-y-3"><?= csrf_field() ?><input type="hidden" name="application_id" value="<?= e($app['id']) ?>">
          <label class="block">Reason for rejection <input name="reason" maxlength="500" class="w-full p-2" placeholder="Required when rejecting"></label>
          <button name="decision" value="approve" class="bg-blue-600 text-white rounded-xl px-4 py-2 font-semibold" onclick="return confirm('Approve this application for setup?')">Approve</button>
          <button name="decision" value="reject" class="bg-red-700 text-white rounded-xl px-4 py-2 font-semibold" onclick="return confirm('Reject this application?')">Reject</button>
        </form>
      <?php elseif ($app['status'] === 'approved' && in_array($app['shop_status'], ['pending_setup','active','suspended'], true)): ?>
        <?php $action=['pending_setup'=>'activate','active'=>'suspend','suspended'=>'resume'][$app['shop_status']]; ?>
        <form method="post" class="space-y-3"><?= csrf_field() ?><input type="hidden" name="application_id" value="<?= e($app['id']) ?>">
          <label class="flex items-center gap-2"><input type="checkbox" name="confirmed" value="yes" required> <?= $action === 'activate' ? 'I have checked the storefront URL, DNS and HTTPS.' : 'I confirm this storefront status change.' ?></label>
          <button name="decision" value="<?= e($action) ?>" class="bg-blue-600 text-white rounded-xl px-4 py-2 font-semibold"><?= e(ucfirst($action)) ?></button>
        </form>
      <?php endif ?>
    </article>
  <?php endforeach ?>
  <div class="flex gap-4"><span>Page <?= e($page) ?></span><?php if ($page > 1): ?><a href="?page=<?= e($page-1) ?>">Previous</a><?php endif ?><?php if ($has_next): ?><a href="?page=<?= e($page+1) ?>">Next</a><?php endif ?></div>
</div>
