<div class="max-w-5xl">
  <h1 class="text-2xl font-bold mb-6">AI Knowledge Base</h1>
  <?php if (!empty($feedback_error)): ?><div class="mb-4 rounded-xl bg-red-50 p-4 text-red-700">Feedback data could not be loaded.</div><?php endif; ?>
  <div class="grid grid-cols-2 gap-4 mb-6">
    <div class="rounded-2xl bg-white p-5 border border-slate-200"><div class="text-sm text-slate-500">Helpful answers</div><div class="text-2xl font-bold"><?= e($feedback_counts['helpful'] ?? 0) ?></div></div>
    <div class="rounded-2xl bg-white p-5 border border-slate-200"><div class="text-sm text-slate-500">Unanswered feedback</div><div class="text-2xl font-bold"><?= e($unanswered_count) ?></div></div>
  </div>
  <form method="post" action="/admin/ai-knowledge/create" class="grid gap-3 rounded-2xl bg-white p-5 border border-slate-200 mb-8">
    <?= csrf_field() ?>
    <input name="title" required placeholder="Title" class="rounded-xl border border-slate-200 px-4 py-3">
    <select name="category" class="rounded-xl border border-slate-200 px-4 py-3"><?php foreach ($categories as $category): ?><option><?= e($category) ?></option><?php endforeach; ?></select>
    <textarea name="content" required rows="5" placeholder="Answer content" class="rounded-xl border border-slate-200 px-4 py-3"></textarea>
    <input name="keywords" placeholder="Keywords" class="rounded-xl border border-slate-200 px-4 py-3">
    <button class="rounded-xl bg-blue-600 px-5 py-3 text-white font-bold" type="submit">Create entry</button>
  </form>
  <div class="space-y-4">
    <?php foreach ($entries as $entry): ?>
      <form method="post" action="/admin/ai-knowledge/<?= (int)$entry['id'] ?>/edit" class="grid gap-3 rounded-2xl bg-white p-5 border border-slate-200">
        <?= csrf_field() ?>
        <div class="flex gap-3"><input name="title" value="<?= e($entry['title']) ?>" class="flex-1 rounded-xl border border-slate-200 px-4 py-3"><select name="category" class="rounded-xl border border-slate-200 px-4 py-3"><?php foreach ($categories as $category): ?><option <?= $entry['category']===$category?'selected':'' ?>><?= e($category) ?></option><?php endforeach; ?></select></div>
        <textarea name="content" rows="4" class="rounded-xl border border-slate-200 px-4 py-3"><?= e($entry['content']) ?></textarea>
        <input name="keywords" value="<?= e($entry['keywords']) ?>" class="rounded-xl border border-slate-200 px-4 py-3">
        <label class="text-sm"><input type="checkbox" name="is_active" <?= $entry['is_active']?'checked':'' ?>> Active</label>
        <div class="flex gap-2"><button class="rounded-xl bg-blue-600 px-4 py-2 text-white" type="submit">Save</button></div>
      </form>
      <form method="post" action="/admin/ai-knowledge/<?= (int)$entry['id'] ?>/delete" class="-mt-3 mb-4 text-right"><?= csrf_field() ?><button class="rounded-lg px-3 py-1 text-sm text-red-600" type="submit" onclick="return confirm('Delete this entry?')">Delete</button></form>
    <?php endforeach; ?>
  </div>
</div>
