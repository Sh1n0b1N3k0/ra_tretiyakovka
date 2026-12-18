<?php
declare(strict_types=1);

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\UI\Extension;
use Bitrix\Main\Web\Json;

Extension::load(['ui.vue']);

$containerId = htmlspecialcharsbx($arResult['CONTAINER_ID']);
$configJson = Json::encode([
    'qty' => $arResult['QTY'],
    'maxQuantity' => $arResult['MAX_QTY'],
    'dates' => $arResult['DATES'],
    'returnDatePreview' => $arResult['RETURN_DATE_PREVIEW'],
    'debounceDelay' => 300,
    'editBooking' => $arResult['EDIT_BOOKING'] ?? null,
    'formTimeout' => $arResult['FORM_TIMEOUT'] ?? 0,
    'formKey' => $arResult['FORM_KEY'] ?? 'booking-create',
    'userId' => $arResult['USER_ID'] ?? 0,
    'hasActiveBooking' => $arResult['HAS_ACTIVE_BOOKING'] ?? false,
    'today' => $arResult['TODAY'] ?? '',
    'maxDate' => $arResult['MAX_DATE'] ?? '',
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<div id="<?= $containerId ?>" class="booking-form" data-booking-form>
    <script type="application/json" data-booking-form-config><?= $configJson ?></script>
    <div data-booking-form-fallback>
        <label class="booking-form__label">
            Количество карт
            <input
                class="booking-form__quantity"
                type="number"
                inputmode="numeric"
                name="card_qty"
                min="1"
                max="<?= (int)$arResult['MAX_QTY'] ?>"
                value="<?= (int)$arResult['QTY'] ?>"
                data-booking-qty
            >
        </label>
        <div class="booking-form__matrix" aria-label="Доступность карт по датам">
            <?php foreach ($arResult['DATES'] as $date): ?>
                <?php $selectable = $date['status'] === 'available'; ?>
                <button
                    type="button"
                    class="booking-form__cell <?= htmlspecialcharsbx($date['status']) ?>"
                    data-date="<?= htmlspecialcharsbx($date['date']) ?>"
                    <?= $selectable ? '' : 'disabled' ?>
                >
                    <span class="booking-form__date"><?= htmlspecialcharsbx($date['display_date']) ?></span>
                    <span class="booking-form__weekday"><?= htmlspecialcharsbx($date['weekday']) ?></span>
                    <span class="booking-form__available">Доступно: <?= (int)$date['available'] ?></span>
                </button>
            <?php endforeach; ?>
        </div>
    </div>
    <noscript>Для выбора диапазона и пересчёта доступности включите JavaScript.</noscript>
</div>
