<?php
declare(strict_types=1);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php');

global $APPLICATION;
$APPLICATION->SetTitle('Рабочее место администратора');

require dirname(__DIR__) . '/_nav.php';

$tab = (string)($_GET['tab'] ?? '');
?>
<h1>Закрытый раздел /booking/admin/</h1>
<p>
    <a href="/booking/admin/">Доска</a> |
    <a href="/booking/admin/?tab=nsi">Панель НСИ</a> |
    <a href="/booking/admin/?tab=log">Журнал событий</a>
</p>
<section data-page-section="admin-content">
<?php if ($tab === 'nsi'): ?>
    <?php $APPLICATION->IncludeComponent('enplus:nsi.panel', '', []); ?>
<?php elseif ($tab === 'log'): ?>
    <?php $APPLICATION->IncludeComponent('enplus:eventlog', '', []); ?>
<?php else: ?>
    <?php $APPLICATION->IncludeComponent('enplus:admin.board', '', []); ?>
<?php endif; ?>
</section>
<?php require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php'); ?>
