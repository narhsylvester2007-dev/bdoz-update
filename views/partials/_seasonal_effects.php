<?php if (in_array($seasonal_theme, ['christmas','new_month','new_year'], true)): ?>
<div class="seasonal-confetti" aria-hidden="true">
    <?php for ($i=0; $i<28; $i++): ?>
    <span style="left:<?= ($i * 43) % 100 ?>%;--seasonal-drift:<?= $i % 2 === 0 ? '32px' : '-32px' ?>;animation-duration:<?= 8 + ($i % 7) ?>s;animation-delay:-<?= ($i * 7) % 13 ?>s"></span>
    <?php endfor ?>
</div>
<?php endif ?>
