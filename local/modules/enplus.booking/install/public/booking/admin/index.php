<?php
declare(strict_types=1);

use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Access\BookingAccessPolicy;
use Beta\Enplus\Booking\Access\Model\UserModel;
use Beta\Enplus\Booking\Service\PublicPageUrl;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Context;
use Bitrix\Main\DI\ServiceLocator;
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
        (string)($_SERVER['REQUEST_URI'] ?? '/booking/admin/')
    );
    LocalRedirect($loginUrl);
}

$policy = ServiceLocator::getInstance()->get(BookingAccessPolicy::class);
$userModel = UserModel::createFromId((int)$USER->GetID());
if (!$policy->can($userModel, ActionDictionary::ACTION_ADMIN_WORKSPACE)) {
    Context::getCurrent()->getResponse()->setStatus(403);
    http_response_code(403);
    require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php';
    global $APPLICATION;
    $APPLICATION->SetTitle('Доступ запрещён');
    http_response_code(403);
    ?>
    <section data-page-section="admin-denied">
        <h1>Доступ запрещён</h1>
        <p>У вас недостаточно прав для работы с этим разделом.</p>
    </section>
    <?php
    require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php';
    exit;
}

require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php';

global $APPLICATION;
$APPLICATION->SetTitle('Рабочее место администратора');

$tab = (string)($_GET['tab'] ?? '');
?>
<h1>Рабочее место</h1>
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
<?php require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php'; ?>
