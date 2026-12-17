<?php
declare(strict_types=1);

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\UI\Extension;

Extension::load(['ui.vue', 'ui.dialogs.messagebox']);
$containerId = htmlspecialcharsbx($arResult['CONTAINER_ID']);
?>
<div id="<?= $containerId ?>" class="admin-board" data-admin-board>
    <noscript>Для работы с доской администратора включите JavaScript.</noscript>
</div>
