<div class="max-w-3xl space-y-5">
  <div><h1 class="text-2xl font-bold">My Storefront</h1><p class="text-slate-500">Submit your shop details for review and manage your shop branding.</p></div>
  <?php if ($storefront): ?>
    <div class="bg-white rounded-2xl p-6"><h2 class="font-bold"><?= e($storefront['name']) ?></h2><p>Status: <?= e($storefront['status']) ?> · <?= e($storefront['subdomain']) ?>.<?= e($base_domain) ?></p></div>
    <form method="post" class="bg-white rounded-2xl p-6 space-y-4"><?= csrf_field() ?><input type="hidden" name="action" value="save_branding">
      <label class="block">Shop name<input class="block w-full p-3" name="shop_name" maxlength="120" required value="<?= e($storefront['name']) ?>"></label>
      <label class="block">Tagline<input class="block w-full p-3" name="tagline" maxlength="160" value="<?= e($storefront['tagline'] ?? '') ?>"></label>
      <label class="block">Description<textarea class="block w-full p-3" name="description" maxlength="2000"><?= e($storefront['description'] ?? '') ?></textarea></label>
      <label class="block">Primary colour <input type="color" name="primary_color" value="<?= e($storefront['primary_color']) ?>"></label>
      <label class="block">Accent colour <input type="color" name="accent_color" value="<?= e($storefront['accent_color']) ?>"></label>
      <button class="bg-blue-600 text-white rounded-xl px-5 py-3 font-semibold">Save branding</button>
    </form>
  <?php elseif ($application && in_array($application['status'], ['pending','approved'], true)): ?>
    <div class="bg-white rounded-2xl p-6"><h2 class="font-bold">Application <?= e($application['status']) ?></h2><p><?= e($application['shop_name']) ?> · <?= e($application['requested_subdomain']) ?>.<?= e($base_domain) ?></p><?php if ($application['status'] === 'approved'): ?><p>Contact support if your storefront is not available.</p><?php endif ?></div>
  <?php else: ?>
    <?php if ($application && $application['status'] === 'rejected'): ?><div class="bg-white rounded-2xl p-5"><strong>Application needs changes</strong><p><?= e($application['review_reason']) ?></p></div><?php endif ?>
    <form method="post" class="bg-white rounded-2xl p-6 space-y-4"><?= csrf_field() ?>
      <label class="block">Shop name<input class="block w-full p-3" name="shop_name" maxlength="120" value="<?= e($application['shop_name'] ?? '') ?>" required></label>
      <label class="block">Shop subdomain (.<?= e($base_domain) ?>)<input class="block w-full p-3" name="subdomain" maxlength="63" value="<?= e($application['requested_subdomain'] ?? '') ?>" required></label>
      <label class="block">Custom domain (optional, without https://)<input class="block w-full p-3" name="custom_domain" maxlength="253" value="<?= e($application['custom_domain'] ?? '') ?>"></label>
      <label class="block">Business name<input class="block w-full p-3" name="business_name" maxlength="160" value="<?= e($application['business_name'] ?? '') ?>" required></label>
      <label class="block">Contact name<input class="block w-full p-3" name="contact_name" maxlength="120" value="<?= e($application['contact_name'] ?? '') ?>" required></label>
      <label class="block">Contact email<input class="block w-full p-3" type="email" name="contact_email" maxlength="120" value="<?= e($application['contact_email'] ?? $current_user['email']) ?>" required></label>
      <label class="block">Contact phone<input class="block w-full p-3" name="contact_phone" maxlength="30" value="<?= e($application['contact_phone'] ?? $current_user['phone'] ?? '') ?>" required></label>
      <label class="block">Business description (optional)<textarea class="block w-full p-3" name="business_description" maxlength="2000"><?= e($application['business_description'] ?? '') ?></textarea></label>
      <p class="text-sm text-slate-500">Customer payments are processed through BDOZ. Domains require DNS and HTTPS verification before activation.</p>
      <button class="bg-blue-600 text-white rounded-xl px-5 py-3 font-semibold">Submit application</button>
    </form>
  <?php endif ?>
</div>
