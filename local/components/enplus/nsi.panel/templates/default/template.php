<?php
declare(strict_types=1);

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\UI\Extension;
use Bitrix\Main\Web\Json;

Extension::load(['ui.vue']);

$containerId = htmlspecialcharsbx($arResult['CONTAINER_ID']);
$itemsJson = Json::encode($arResult['STOCKS'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<div id="<?= $containerId ?>" class="nsi-panel" data-nsi-panel>
    <script type="application/json" data-nsi-panel-items><?= $itemsJson ?></script>
    <noscript>
        <table class="nsi-panel__table">
            <thead>
            <tr>
                <th>Дата</th>
                <th>Всего</th>
                <th>Доступно</th>
                <th>Зарезервировано</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($arResult['STOCKS'] as $stock): ?>
                <tr>
                    <td><?= htmlspecialcharsbx($stock['display_date']) ?></td>
                    <td><?= (int)$stock['total'] ?></td>
                    <td><?= (int)$stock['available'] ?></td>
                    <td><?= (int)$stock['reserved'] ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p>Для редактирования остатков включите JavaScript.</p>
    </noscript>
</div>
