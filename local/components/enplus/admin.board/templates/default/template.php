<?php
declare(strict_types=1);

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\UI\Extension;
use Bitrix\Main\Web\Json;

Extension::load(['ui.vue', 'ui.dialogs.messagebox']);
$containerId = htmlspecialcharsbx($arResult['CONTAINER_ID']);
$accessJson = Json::encode(
    $arResult['UI_ACCESS'] ?? ['role' => 'anonymous', 'userId' => 0, 'permissions' => []],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
?>
<div id="<?= $containerId ?>" class="admin-board enplus-ui" data-admin-board>
    <script type="application/json" data-admin-board-config><?= $accessJson ?></script>
    <noscript>Для работы с доской администратора включите JavaScript.</noscript>
</div>
