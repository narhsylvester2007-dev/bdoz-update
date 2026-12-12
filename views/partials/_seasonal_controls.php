<style>
    .seasonal-controls { display:grid;gap:12px;width:100%;max-width:620px; }
    .seasonal-controls label { display:grid;gap:5px;font-size:13px;font-weight:600; }
    .seasonal-controls input,.seasonal-controls select { box-sizing:border-box;width:100%;padding:9px;border:1px solid #94a3b8;border-radius:8px;background:#fff;color:#172033;font:inherit; }
    .seasonal-controls input[type="color"] { min-height:44px;padding:4px;cursor:pointer; }
    .seasonal-controls .seasonal-dates { display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px; }
    .seasonal-controls .seasonal-help { margin:0;color:#64748b;font-size:12px; }
    .seasonal-preview { padding:18px;border-radius:16px;background:#e2e8f0;color:#172033; }
    .seasonal-preview[data-theme="christmas"] { background:linear-gradient(115deg,#124b3e,#176b52 55%,#a62b38);color:#fff; }
    .seasonal-preview[data-theme="new_month"] { background:linear-gradient(115deg,#25246c,#4858a8 55%,#9d5a92);color:#fff; }
    .seasonal-preview[data-theme="new_year"] { background:linear-gradient(115deg,#172554,#4338ca 55%,#b77a19);color:#fff; }
    .seasonal-preview strong { display:block;font-size:19px; }
    .seasonal-preview p { margin:5px 0 0;font-size:13px; }
</style>
<?php if (!empty($seasonal_storefront_style)) include __DIR__ . '/_seasonal_storefront_style.php'; ?>
<div class="seasonal-controls">
    <label>Seasonal theme
        <select name="theme">
            <option value="off" <?= ($seasonal_settings['theme'] ?? 'off') === 'off' ? 'selected' : '' ?>>Off</option>
            <option value="christmas" <?= ($seasonal_settings['theme'] ?? 'off') === 'christmas' ? 'selected' : '' ?>>Christmas</option>
            <option value="new_month" <?= ($seasonal_settings['theme'] ?? 'off') === 'new_month' ? 'selected' : '' ?>>Happy New Month</option>
            <option value="new_year" <?= ($seasonal_settings['theme'] ?? 'off') === 'new_year' ? 'selected' : '' ?>>Happy New Year</option>
        </select>
    </label>
    <label>Custom greeting (optional)
        <input name="greeting" maxlength="160" value="<?= e($seasonal_settings['greeting'] ?? '') ?>" placeholder="Leave blank for the default greeting">
    </label>
    <?php if (!empty($seasonal_storefront_style)): ?>
    <div class="seasonal-dates">
        <label>Seasonal colour<input type="color" name="seasonal_color" value="<?= e($seasonal_storefront_style['color']) ?>"></label>
        <label>Seasonal accent<input type="color" name="seasonal_accent" value="<?= e($seasonal_storefront_style['accent']) ?>"></label>
    </div>
    <label>Seasonal design
        <select name="seasonal_design">
            <option value="glow" <?= ($seasonal_storefront_style['design'] ?? '') === 'glow' ? 'selected' : '' ?>>Glow</option>
            <option value="framed" <?= ($seasonal_storefront_style['design'] ?? '') === 'framed' ? 'selected' : '' ?>>Framed</option>
            <option value="centered" <?= ($seasonal_storefront_style['design'] ?? '') === 'centered' ? 'selected' : '' ?>>Centered</option>
        </select>
    </label>
    <?php endif ?>
    <div class="seasonal-dates">
        <label>Start date (optional)<input type="date" name="start_date" value="<?= e($seasonal_settings['start_date'] ?? '') ?>"></label>
        <label>End date (optional)<input type="date" name="end_date" value="<?= e($seasonal_settings['end_date'] ?? '') ?>"></label>
    </div>
    <p class="seasonal-help">Use both dates to schedule the theme, inclusive, in Ghana time. Outside those dates it is off. Leave both blank to use it continuously.</p>
    <div class="seasonal-preview<?php if (!empty($seasonal_storefront_style)): ?> storefront-seasonal<?php endif ?>" data-theme="off"<?php if (!empty($seasonal_storefront_style)): ?> data-design="<?= e($seasonal_storefront_style['design']) ?>" style="--seasonal-color:<?= e($seasonal_storefront_style['color']) ?>;--seasonal-accent:<?= e($seasonal_storefront_style['accent']) ?>"<?php endif ?> aria-label="Theme preview" aria-live="polite">
        <strong>Theme preview</strong><p>Select a theme to preview it.</p>
    </div>
    <script>
        (function () {
            const controls = document.currentScript.parentElement;
            const theme = controls.querySelector('[name="theme"]');
            const greeting = controls.querySelector('[name="greeting"]');
            const preview = controls.querySelector('.seasonal-preview');
            const color = controls.querySelector('[name="seasonal_color"]');
            const accent = controls.querySelector('[name="seasonal_accent"]');
            const design = controls.querySelector('[name="seasonal_design"]');
            const titles = {off: 'Seasonal theme off', christmas: 'Merry Christmas!', new_month: 'Happy New Month!', new_year: 'Happy New Year!'};
            const messages = {off: 'No seasonal banner will be shown.', christmas: 'Wishing you a season full of joy and connection.', new_month: "Here's to new opportunities and a wonderful month ahead.", new_year: 'Wishing you a bright and joyful new year.'};
            function update() {
                preview.dataset.theme = theme.value;
                preview.querySelector('strong').textContent = titles[theme.value];
                preview.querySelector('p').textContent = theme.value === 'off' ? messages.off : (greeting.value.trim() || messages[theme.value]);
                if (color && accent && design) {
                    preview.style.setProperty('--seasonal-color', color.value);
                    preview.style.setProperty('--seasonal-accent', accent.value);
                    preview.dataset.design = design.value;
                }
            }
            theme.addEventListener('change', update);
            greeting.addEventListener('input', update);
            if (color && accent && design) {
                color.addEventListener('input', update);
                accent.addEventListener('input', update);
                design.addEventListener('change', update);
            }
            update();
        })();
    </script>
</div>
