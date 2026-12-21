<?php
declare(strict_types=1);

use Beta\Enplus\Booking\Service\PublicPageUrl;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

if (!Loader::includeModule('enplus.booking')) {
    throw new RuntimeException('Cannot load enplus.booking');
}

global $USER;
if (!is_object($USER) || !$USER->IsAuthorized()) {
    $loginUrl = PublicPageUrl::buildLoginUrl(
        (string)Option::get('enplus.booking', 'login_page_url', '/auth/'),
        (string)Option::get('enplus.booking', 'login_redirect_param', 'redirect'),
        (string)($_SERVER['REQUEST_URI'] ?? '/booking/')
    );
    LocalRedirect($loginUrl);
}

require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php';

global $APPLICATION;
$APPLICATION->SetTitle('Бронирование промо-карт');
?>
<h1>Бронирование промо-карт</h1>
<section data-page-section="booking-form">
    <?php $APPLICATION->IncludeComponent('enplus:booking.form', '', []); ?>
</section>
<hr>
<section data-page-section="booking-my">
    <?php $APPLICATION->IncludeComponent('enplus:booking.my', '', []); ?>
</section>
<?php require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php'; ?>
