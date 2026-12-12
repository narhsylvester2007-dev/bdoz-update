<section style="max-width:1000px;color:var(--c-text)">
<h1>Database Backups</h1>
<p>Download a private database backup. Files contain sensitive information; store copies securely.</p>
<p>Backups are intended to run every two hours after the server cron is configured. Files older than 30 days are removed after a successful backup. This page lists files; it does not verify the cron schedule or whether a backup can be restored.</p>
<?php if ($error): ?><div role="alert"><?= e($error) ?></div>
<?php elseif ($backups): ?><div style="overflow-x:auto;background:var(--c-surface);padding:1rem;border-radius:12px"><table style="width:100%;text-align:left"><thead><tr><th>Backup</th><th>Created (UTC)</th><th>Size</th><th></th></tr></thead><tbody><?php foreach ($backups as $backup): ?><tr><td><?= e($backup['filename']) ?></td><td><?= e($backup['created_at']) ?></td><td><?= e($backup['size_mb']) ?> MB</td><td><a href="/admin/backups/download/<?= e(rawurlencode($backup['filename'])) ?>">Download</a></td></tr><?php endforeach; ?></tbody></table></div>
<?php else: ?><p>No backups found. Check the cron setup and server logs.</p><?php endif; ?>
<p>Keep an encrypted copy away from the hosting account and periodically test restoration into a separate database.</p>
</section>
