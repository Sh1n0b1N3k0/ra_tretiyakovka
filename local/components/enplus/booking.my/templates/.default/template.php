<?php
declare(strict_types=1);

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\UI\Extension;
use Bitrix\Main\Web\Json;

Extension::load(['ui.vue']);
$containerId = htmlspecialcharsbx($arResult['CONTAINER_ID']);
$itemsJson = Json::encode($arResult['ITEMS'] ?? $arResult['items'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$items = $arResult['ITEMS'] ?? $arResult['items'];
?>
<div id="<?= $containerId ?>" class="booking-my enplus-ui" data-booking-my>
    <script type="application/json" data-booking-my-items><?= $itemsJson ?></script>
    <h2>Мои активные брони</h2>
    <div data-booking-my-fallback>
        <?php if ($items === []): ?>
            <div class="a-card a-card--main-page booking-my__empty" role="status">
                <strong>Нет активных броней</strong>
                <span>Выберите даты и количество карт в форме ниже, чтобы создать бронь.</span>
            </div>
        <?php endif; ?>
        <?php foreach ($items as $item): ?>
            <article class="a-card a-card--main-page booking-my__card" data-booking-id="<?= (int)$item['id'] ?>">
                <strong><?= htmlspecialcharsbx($item['status_title']) ?></strong>
                <span><?= htmlspecialcharsbx($item['date_from']) ?> — <?= htmlspecialcharsbx($item['date_to']) ?></span>
                <span>Карт: <?= (int)$item['card_qty'] ?></span>
            </article>
        <?php endforeach; ?>
    </div>
</div>
