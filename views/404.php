<?php
/**
 * LAMBDA – stránka 404 a zároveň informační placeholder pro ještě neimplementované routy.
 */
declare(strict_types=1);

$message = $message ?? 'Požadovaná stránka neexistuje.';
$placeholder = $placeholder ?? false;
$errorSticker = $placeholder ? 'mraky' : 'noc';
?>
<section class="card error-card">
    <p class="eyebrow"><?= e($placeholder ? 'Připravujeme' : '404') ?></p>
    <h1><?= e($placeholder ? 'Tato stránka se připravuje' : 'Stránka nebyla nalezena') ?></h1>
    <p><?= e($message) ?></p>
    <a class="button" href="<?= e(url('/')) ?>">Zpět na přehled</a>
    <img
        class="sticker sticker--error"
        src="<?= e(url('public/img/mascot/' . $errorSticker . '.png')) ?>"
        alt=""
        width="128"
        height="128"
        loading="lazy"
        decoding="async"
    >
</section>
