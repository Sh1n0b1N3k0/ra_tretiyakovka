<?php
declare(strict_types=1);

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\UI\Extension;

Extension::load(['ui.vue']);
$containerId = htmlspecialcharsbx($arResult['CONTAINER_ID']);
?>
<div id="<?= $containerId ?>" class="eventlog enplus-ui" data-eventlog>
    <noscript>Для просмотра и фильтрации журнала событий включите JavaScript.</noscript>
</div>
