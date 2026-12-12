<?php
$fields = ['brand_name' => 'Brand name', 'brand_short' => 'Short name', 'brand_tagline' => 'Tagline', 'brand_logo_url' => 'Logo URL', 'support_email' => 'Support email', 'support_phone' => 'Support phone', 'support_whatsapp' => 'Support WhatsApp'];
$colors = ['brand_primary' => 'Primary', 'brand_accent' => 'Accent', 'brand_bg' => 'Background', 'brand_surface' => 'Surface', 'brand_text' => 'Text'];
?>
<style>
.branding-page{max-width:1000px;color:var(--c-text);background:var(--c-bg);padding:1.5rem;border-radius:14px}.branding-page h1{font-size:1.75rem;margin:0 0 .4rem}.branding-page p{opacity:.8}.branding-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:1rem}.branding-card{background:var(--c-surface);border:1px solid color-mix(in srgb,var(--c-text) 20%,transparent);border-radius:14px;padding:1.25rem;margin:1rem 0}.branding-page label{display:block;font-weight:600;margin-bottom:.35rem}.branding-page input:not([type=color]){box-sizing:border-box;width:100%;padding:.65rem;border:1px solid #94a3b8;border-radius:7px;background:var(--c-bg);color:var(--c-text)}.branding-page input[type=color]{width:100%;height:42px;border:0;background:transparent}.branding-page button{border:0;border-radius:8px;padding:.7rem 1rem;background:var(--c-primary);color:white;cursor:pointer;font-weight:700}.branding-page .reset{background:transparent;color:var(--c-text);border:1px solid #94a3b8}.branding-preview{padding:1rem;border-radius:10px;background:var(--preview-bg);color:var(--preview-text)}.branding-preview-card{padding:1rem;border-radius:8px;background:var(--preview-surface)}.branding-preview strong{color:var(--preview-primary)}.branding-preview button{background:var(--preview-accent);color:#111}.branding-preview img{max-width:90px;max-height:65px;object-fit:contain}
.branding-page{background:#f8fafc;color:#0f172a}.branding-card{background:#fff;border-color:#cbd5e1}.bdoz-dashboard main .branding-page label{color:#334155}.branding-page .reset{color:#0f172a}.branding-page input:not([type=color]){background:#fff;color:#0f172a}
html.dark .branding-page{background:#0f172a;color:#f1f5f9}html.dark .branding-card{background:#1e293b;border-color:#475569}html.dark .bdoz-dashboard main .branding-page label{color:#e2e8f0}html.dark .branding-page .reset{color:#f1f5f9}
</style>
<section class="branding-page">
<h1>Branding &amp; Theme</h1><p>Customize your brand, colours and support details.</p>
<form method="post" enctype="multipart/form-data" id="branding-form"><?= csrf_field() ?>
<div class="branding-card"><h2>Brand details</h2><div class="branding-grid">
<?php foreach ($fields as $key => $label): ?><div><label for="<?= e($key) ?>"><?= e($label) ?></label><input id="<?= e($key) ?>" name="<?= e($key) ?>" maxlength="200" value="<?= e(setting($key)) ?>" <?= in_array($key, ['brand_name','brand_short'], true) ? 'required' : '' ?>></div><?php endforeach; ?>
<div><label for="brand_logo">Upload logo</label><input type="file" id="brand_logo" name="brand_logo" accept=".jpg,.jpeg,.png,.webp,.svg,image/jpeg,image/png,image/webp,image/svg+xml"><small>JPG, PNG, WebP or SVG, up to 2 MB. Upload replaces the URL.</small></div>
</div></div>
<div class="branding-card"><h2>Colours</h2><p>Brand colours influence the site theme; light and dark surfaces are adjusted for readability. Seasonal and storefront themes may override them.</p><div class="branding-grid"><?php foreach ($colors as $key => $label): ?><div><label for="<?= e($key) ?>"><?= e($label) ?></label><input type="color" id="<?= e($key) ?>" name="<?= e($key) ?>" value="<?= e(\App\Core\Settings::color($key)) ?>"></div><?php endforeach; ?></div></div>
<div class="branding-card"><h2>Live preview</h2><div class="branding-preview" id="branding-preview"><div class="branding-preview-card"><img id="preview-logo" alt=""><p><strong id="preview-name"></strong></p><p id="preview-tagline"></p><button type="button">Get started</button></div></div></div>
<button type="submit" name="action" value="save">Save changes</button>
</form>
<form method="post" action="/admin/seasonal-theme" class="branding-card">
<?= csrf_field() ?>
<input type="hidden" name="form_token" value="<?= e($seasonal_theme_token ?? '') ?>">
<h2>Season theme</h2>
<p>Christmas (December 1–25) and New Year (December 26–January 3) follow the calendar until a theme is saved. Saving a theme without dates keeps it active continuously. Storefronts may use their own seasonal settings.</p>
<?php include BASE_PATH . '/views/partials/_seasonal_controls.php'; ?>
<button type="submit">Save seasonal theme</button>
</form>
<div class="branding-card"><h2>Seasonal music</h2><p>Upload MP3 tracks for Christmas, New Year and New Month playlists.</p><a href="/admin/seasonal-music" style="display:inline-block;margin-top:.75rem;padding:.7rem 1rem;border-radius:8px;background:var(--c-primary);color:#fff;font-weight:700;text-decoration:none">Upload seasonal music</a></div>
<form method="post" onsubmit="return confirm('Reset branding to defaults?')" style="margin-top:1rem"><?= csrf_field() ?><button type="submit" name="action" value="reset" class="reset">Reset to defaults</button></form>
</section>
<script>
(()=>{const form=document.getElementById('branding-form'), preview=document.getElementById('branding-preview'), logo=document.getElementById('preview-logo');let objectUrl;function update(){for(const [id,prop] of Object.entries({brand_primary:'primary',brand_accent:'accent',brand_bg:'bg',brand_surface:'surface',brand_text:'text'}))preview.style.setProperty('--preview-'+prop,document.getElementById(id).value);document.getElementById('preview-name').textContent=document.getElementById('brand_name').value;document.getElementById('preview-tagline').textContent=document.getElementById('brand_tagline').value;const file=document.getElementById('brand_logo').files[0];if(objectUrl)URL.revokeObjectURL(objectUrl);objectUrl=file?URL.createObjectURL(file):null;const url=objectUrl||document.getElementById('brand_logo_url').value;logo.hidden=!url;if(url)logo.src=url;else logo.removeAttribute('src')}form.addEventListener('input',update);form.addEventListener('change',update);update()})();
</script>
