<?php if (in_array($seasonal_theme, ['christmas','new_month','new_year'], true)): ?>
<style>
    .seasonal-banner { position:relative;overflow:hidden;isolation:isolate;display:flex;align-items:center;gap:18px;margin:0 0 22px;padding:22px 24px;border:1px solid rgba(255,255,255,.25);border-radius:20px;color:#fff;box-shadow:0 12px 30px rgba(15,23,42,.14); }
    .seasonal-banner.christmas { background:linear-gradient(115deg,#124b3e,#176b52 55%,#a62b38); }
    .seasonal-banner.new-month { background:linear-gradient(115deg,#25246c,#4858a8 55%,#9d5a92); }
    .seasonal-banner.new-year { background:linear-gradient(115deg,#172554,#4338ca 55%,#b77a19); }
    [data-seasonal-theme="christmas"] #sidebar, body[data-seasonal-theme="christmas"] .sidebar { box-shadow:inset 4px 0 #b84048; }
    [data-seasonal-theme="new_month"] #sidebar, body[data-seasonal-theme="new_month"] .sidebar { box-shadow:inset 4px 0 #a88bdd; }
    [data-seasonal-theme="new_year"] #sidebar, body[data-seasonal-theme="new_year"] .sidebar { box-shadow:inset 4px 0 #e7b653; }
    [data-seasonal-theme="christmas"] > div > header, body[data-seasonal-theme="christmas"] .topbar { box-shadow:inset 0 -3px #a5434d; }
    [data-seasonal-theme="new_month"] > div > header, body[data-seasonal-theme="new_month"] .topbar { box-shadow:inset 0 -3px #9f82d0; }
    [data-seasonal-theme="new_year"] > div > header, body[data-seasonal-theme="new_year"] .topbar { box-shadow:inset 0 -3px #e7b653; }
    .seasonal-banner::after { content:"";position:absolute;z-index:-1;right:-34px;top:-85px;width:210px;height:210px;border:1px solid rgba(255,255,255,.2);border-radius:50%;box-shadow:0 0 0 25px rgba(255,255,255,.05),0 0 0 50px rgba(255,255,255,.04);pointer-events:none; }
    .seasonal-icon { flex:0 0 50px;width:50px;height:50px;display:grid;place-items:center;border:1px solid rgba(255,255,255,.3);border-radius:15px;background:rgba(255,255,255,.14);font-size:26px;animation:seasonal-float 3s ease-in-out infinite; }
    .seasonal-copy { min-width:0; }
    .seasonal-eyebrow { margin:0 0 5px;color:#fff;font-size:10px;font-weight:800;letter-spacing:.14em;text-transform:uppercase;opacity:.85; }
    .seasonal-title { margin:0;color:#fff;font-size:clamp(20px,4vw,27px);font-weight:800;line-height:1.15; }
    .seasonal-message { margin:6px 0 0;color:#fff;font-size:13px;line-height:1.5;opacity:.9; }
    .seasonal-confetti { position:fixed;inset:0;overflow:hidden;pointer-events:none;z-index:8500; }
    .seasonal-confetti span { position:absolute;top:-20px;width:8px;height:13px;border-radius:2px;background:#f5ce66;opacity:.32;animation:confetti-fall linear infinite; }
    .seasonal-confetti span:nth-child(3n) { background:#fff; }
    .seasonal-confetti span:nth-child(3n + 1) { background:#ff8c9a; }
    @keyframes confetti-fall { from { transform:translateY(0) rotate(0deg); } to { transform:translateY(calc(100vh + 30px)) rotate(540deg); } }
    @keyframes seasonal-float { 50% { transform:translateY(-4px) rotate(4deg); } }
    @media (max-width:480px) { .seasonal-banner { padding:18px;gap:12px; } .seasonal-icon { flex-basis:42px;width:42px;height:42px;font-size:22px; } }
    @media (prefers-reduced-motion:reduce) { .seasonal-icon { animation:none; } .seasonal-confetti { display:none; } }
</style>
<?php if (!empty($seasonal_storefront_style)) include __DIR__ . '/_seasonal_storefront_style.php'; ?>
<div class="seasonal-confetti" aria-hidden="true">
    <?php for ($i=0; $i<24; $i++): ?><span style="left:<?= ($i * 43) % 100 ?>%;animation-duration:<?= 6 + ($i % 5) ?>s;animation-delay:-<?= ($i * 7) % 10 ?>s"></span><?php endfor ?>
</div>
<section class="seasonal-banner <?= $seasonal_theme === 'christmas' ? 'christmas' : ($seasonal_theme === 'new_year' ? 'new-year' : 'new-month') ?><?php if (!empty($seasonal_storefront_style)): ?> storefront-seasonal<?php endif ?>" <?php if (!empty($seasonal_storefront_style)): ?>data-design="<?= e($seasonal_storefront_style['design']) ?>" style="--seasonal-color:<?= e($seasonal_storefront_style['color']) ?>;--seasonal-accent:<?= e($seasonal_storefront_style['accent']) ?>"<?php endif ?> aria-label="Seasonal greeting">
    <?php if (!empty($bdoz_seasonal_dashboard)): ?><div class="bdoz-seasonal-art" aria-hidden="true"><span><?= $seasonal_theme === 'christmas' ? '&#10052;' : '&#10024;' ?></span></div><?php endif ?>
    <span class="seasonal-icon" aria-hidden="true"><?= $seasonal_theme === 'christmas' ? '&#10052;' : '&#10024;' ?></span>
    <div class="seasonal-copy">
        <p class="seasonal-eyebrow">A little celebration from <?= e($seasonal_brand) ?></p>
        <h2 class="seasonal-title"><?= $seasonal_theme === 'christmas' ? 'Merry Christmas!' : ($seasonal_theme === 'new_year' ? 'Happy New Year!' : 'Happy New Month!') ?></h2>
        <p class="seasonal-message"><?= e($seasonal_settings['greeting'] ?: ($seasonal_theme === 'christmas' ? 'Wishing you a season full of joy and connection.' : ($seasonal_theme === 'new_year' ? 'Wishing you a bright and joyful new year.' : "Here's to new opportunities and a wonderful month ahead."))) ?></p>
    </div>
</section>
<?php endif ?>
