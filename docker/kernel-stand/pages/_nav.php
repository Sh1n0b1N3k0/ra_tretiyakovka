<?php
declare(strict_types=1);

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

global $USER;

\Bitrix\Main\Page\Asset::getInstance()->addCss('/local/templates/a-layout/style.css', true);
?>
<nav class="stand-nav" style="display:flex; gap:14px; align-items:center; flex-wrap:wrap; margin:8px 0 16px;" aria-label="Стенд">
    <a href="/booking/">Бронирование</a>
    <a href="/booking/admin/">Рабочее место (R2)</a>
    <a href="/booking/admin/?tab=nsi">НСИ</a>
    <a href="/booking/admin/?tab=log">Журнал</a>
    <a href="/booking/login.php">Вход</a>
    <a href="/bitrix/admin/">Админка Битрикс</a>
    <?php if ($USER && $USER->IsAuthorized()): ?>
        <span>Вы вошли: <?= htmlspecialcharsbx((string)$USER->GetLogin()) ?> (ID <?= (int)$USER->GetID() ?>)</span>
        <a href="/booking/?logout=yes&amp;<?= bitrix_sessid_get() ?>">Выйти</a>
    <?php else: ?>
        <span>Анонимный пользователь</span>
    <?php endif; ?>
</nav>
