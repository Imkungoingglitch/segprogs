<?php

declare(strict_types=1);
?>
<section class="panel" id="panduan">
    <h2 class="panel-title">Agar cepat ditangani</h2>
    <div class="guide-list">
        <p>Jelaskan kapan kendala mulai terjadi, pesan kesalahan yang muncul, dan langkah yang sudah dicoba.</p>
        <p>Sertakan tangkapan layar. Jangan melampirkan kata sandi atau informasi rahasia.</p>
        <hr class="divider">
        <p class="guide-title">Panduan prioritas</p>
        <p class="guide-line text-red" title="Target penyelesaian <?= e(PRIORITY_SLA_HOURS['high']) ?> jam">Tinggi · Pekerjaan utama terhambat</p>
        <p class="guide-line text-amber" title="Target penyelesaian <?= e(PRIORITY_SLA_HOURS['medium']) ?> jam">Sedang · Ada alternatif sementara</p>
        <p class="guide-line text-green" title="Target penyelesaian <?= e(PRIORITY_SLA_HOURS['low'] / 24) ?> hari">Rendah · Permintaan nonmendesak</p>
    </div>
</section>
