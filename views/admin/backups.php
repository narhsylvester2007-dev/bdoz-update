<style>
.admin-backups { color: #1f2937; }
html.dark .admin-backups { color: #f8fafc; }
</style>

<section class="admin-backups" style="max-width:1000px">
<h1>Database Backups</h1>
<p>These files are copies of the site database and may contain private customer information. Only download or store them where access is restricted.</p>
<p>This page lists existing backups; it does not create them. To create backups automatically, configure a server scheduled task (cron) to run <code>php /path/to/bin/backup.php</code> every two hours. The application cannot confirm whether that task is configured or running. After a successful backup, files older than 30 days are deleted.</p>
<?php if ($error): ?><div role="alert"><?= e($error) ?></div>
<?php elseif ($backups): ?><div style="overflow-x:auto;background:var(--c-surface);padding:1rem;border-radius:12px"><table style="width:100%;text-align:left"><thead><tr><th>Backup</th><th>Created (UTC)</th><th>Size</th><th></th></tr></thead><tbody><?php foreach ($backups as $backup): ?><tr><td><?= e($backup['filename']) ?></td><td><?= e($backup['created_at']) ?></td><td><?= e($backup['size_mb']) ?> MB</td><td><a href="/admin/backups/download/<?= e(rawurlencode($backup['filename'])) ?>">Download</a></td></tr><?php endforeach; ?></tbody></table></div>
<?php else: ?><p>No backup files are available in the configured backup folder. If you expected one, check that the scheduled task has run successfully or create a backup with the CLI command above.</p><?php endif; ?>
<p>Backup downloads are compressed, not encrypted. Encrypt a copy before storing it outside the server account, and periodically test restoring it into a separate test database. A file appearing here does not prove that it can be restored.</p>
</section>
