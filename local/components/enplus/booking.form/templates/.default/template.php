<?php
declare(strict_types=1);

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\UI\Extension;
use Bitrix\Main\Web\Json;
use Beta\Enplus\Booking\Access\ActionDictionary;

Extension::load(['ui.vue']);

$containerId = htmlspecialcharsbx($arResult['CONTAINER_ID']);
$uiAccess = $arResult['UI_ACCESS'] ?? ['role' => 'anonymous', 'userId' => 0, 'permissions' => []];
$uiPermissions = $uiAccess['permissions'] ?? [];
$canAdminister = ($uiPermissions[ActionDictionary::ACTION_ADMIN_WORKSPACE] ?? false) === true;
$canViewNsi = ($uiPermissions[ActionDictionary::ACTION_NSI_VIEW] ?? false) === true;
$canViewLog = ($uiPermissions[ActionDictionary::ACTION_EVENTLOG_VIEW] ?? false) === true;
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
    'deadlineHour' => $arResult['DEADLINE_HOUR'] ?? 16,
    'uiAccess' => $uiAccess,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<nav class="booking-navigation" aria-label="Бронирование" data-booking-navigation>
    <a class="a-button a-button--clear a-button--big" href="/booking/"><span class="a-button__label">Мои брони</span></a>
    <?php if ($canAdminister): ?>
        <a class="a-button a-button--clear a-button--big" href="/booking/admin/" data-role-required="R2"><span class="a-button__label">Рабочее место</span></a>
    <?php endif; ?>
    <?php if ($canViewNsi): ?>
        <a class="a-button a-button--clear a-button--big" href="/booking/admin/?tab=nsi" data-role-required="R2" data-booking-nsi-link><span class="a-button__label">НСИ</span></a>
    <?php endif; ?>
    <?php if ($canViewLog): ?>
        <a class="a-button a-button--clear a-button--big" href="/booking/admin/?tab=log" data-role-required="R2" data-booking-log-link><span class="a-button__label">Журнал событий</span></a>
    <?php endif; ?>
</nav>
<div id="<?= $containerId ?>" class="booking-form enplus-ui" data-booking-form>
    <script type="application/json" data-booking-form-config><?= $configJson ?></script>
    <div data-booking-form-fallback>
        <div class="a-control a-control--default booking-form__control">
            <span class="a-control__label">Количество карт</span>
            <label class="a-control__inner-wrapper">
                <input
                    class="a-input a-input__target booking-form__quantity"
                    type="number"
                    inputmode="numeric"
                    name="card_qty"
                    min="1"
                    max="<?= (int)$arResult['MAX_QTY'] ?>"
                    value="<?= (int)$arResult['QTY'] ?>"
                    data-booking-qty
                >
            </label>
        </div>
        <div class="booking-form__matrix" aria-label="Доступность карт по датам">
            <?php foreach ($arResult['DATES'] as $date): ?>
                <?php $selectable = $date['status'] === 'available'; ?>
                <button
                    type="button"
                    class="a-card a-card--main-page booking-form__cell <?= htmlspecialcharsbx($date['status']) ?>"
                    data-date="<?= htmlspecialcharsbx($date['date']) ?>"
                    <?= $selectable ? '' : 'disabled' ?>
                >
                    <span class="booking-form__date"><?= htmlspecialcharsbx($date['display_date']) ?></span>
                    <span class="booking-form__weekday"><?= htmlspecialcharsbx($date['weekday']) ?></span>
                    <span class="booking-form__available">Осталось карт: <?= (int)$date['available'] ?></span>
                </button>
            <?php endforeach; ?>
        </div>
    </div>
    <noscript>Для выбора диапазона и пересчёта доступности включите JavaScript.</noscript>
</div>
