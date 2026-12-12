<style>
.admin-backups { max-width:1000px; color:#0f172a; }
.admin-backups h1 { margin:0 0 .45rem; color:#0f172a; font-size:clamp(1.8rem,3vw,2.25rem); font-weight:700; line-height:1.2; }
.backup-intro { margin:0 0 1.75rem; color:#64748b; font-size:clamp(1.05rem,2vw,1.25rem); }
.backup-notice { margin:0 0 1.5rem; padding:1.25rem 1.5rem; border:1px solid #bfdbfe; border-radius:12px; background:#eff6ff; color:#1d4ed8; font-size:clamp(1rem,1.8vw,1.25rem); line-height:1.5; }
.backup-notice p { margin:0; }
.backup-results,.backup-empty,.backup-error { padding:1.25rem 1.5rem; border:1px solid #e2e8f0; border-radius:12px; background:#fff; }
.backup-error { border-color:#fecaca; background:#fef2f2; color:#991b1b; }
.backup-security-note { margin-top:1.5rem; color:#64748b; }
html.dark .admin-backups, html.dark .admin-backups h1 { color:#f8fafc; }
html.dark .backup-intro, html.dark .backup-security-note { color:#cbd5e1; }
html.dark .backup-notice { border-color:rgba(96,165,250,.45); background:rgba(30,58,138,.25); color:#bfdbfe; }
html.dark .backup-results, html.dark .backup-empty { border-color:rgba(148,163,184,.25); background:#111827; color:#f8fafc; }
html.dark .backup-error { border-color:rgba(248,113,113,.4); background:rgba(127,29,29,.25); color:#fecaca; }
@media (max-width:600px) {
    .backup-notice,.backup-results,.backup-empty,.backup-error { padding:1rem; }
}
</style>

<section class="admin-backups">
<h1>Database Backups</h1>
<p class="backup-intro">Download a database backup. Backup files may include private customer information; only store them somewhere secure.</p>
<div class="backup-notice" role="note"><p>Automatic backups run every two hours only if a server cron job is configured. Each successful backup deletes files older than 30 days. This page lists existing files; it does not confirm the job ran or test whether a backup can be restored.</p></div>
<?php if ($error): ?><div class="backup-error" role="alert"><?= e($error) ?></div>
<?php elseif ($backups): ?><div class="backup-results" style="overflow-x:auto"><table style="width:100%;text-align:left"><thead><tr><th>Backup</th><th>Created (UTC)</th><th>Size</th><th></th></tr></thead><tbody><?php foreach ($backups as $backup): ?><tr><td><?= e($backup['filename']) ?></td><td><?= e($backup['created_at']) ?></td><td><?= e($backup['size_mb']) ?> MB</td><td><a href="/admin/backups/download/<?= e(rawurlencode($backup['filename'])) ?>">Download</a></td></tr><?php endforeach; ?></tbody></table></div>
<?php else: ?><div class="backup-empty">No backup files are available in the configured folder. If you expected one, check the scheduled task or create a backup with the CLI command described in the project setup guide.</div><?php endif; ?>
<p class="backup-security-note">Backup downloads are compressed, not encrypted. Encrypt a copy before storing it elsewhere, and periodically test restoring it into a separate test database. A file appearing here does not prove that it can be restored.</p>
</section>
