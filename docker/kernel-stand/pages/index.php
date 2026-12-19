<?php
declare(strict_types=1);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php');

global $APPLICATION;
$APPLICATION->SetTitle('Бронирование промо-карт');

require __DIR__ . '/_nav.php';
?>
<h1>Бронирование промо-карт</h1>
<section data-page-section="booking-form">
    <?php $APPLICATION->IncludeComponent('enplus:booking.form', '', []); ?>
</section>
<hr>
<section data-page-section="booking-my">
    <?php $APPLICATION->IncludeComponent('enplus:booking.my', '', []); ?>
</section>
<?php require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php'); ?>
