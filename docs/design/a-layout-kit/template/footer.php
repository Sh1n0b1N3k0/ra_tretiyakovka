<?php
use Bitrix\Main\DI\ServiceLocator;
use Beta\Enplus\Utils\DataProviderInterface;
use Bitrix\Main\Page\Asset;
use Bitrix\Main\Page\AssetShowTargetType;
use Adict\Services\Menu\Menu;
use Bx\Rusal\OpenId\Helper;
use Adict\Services\UserService;
global $APPLICATION;
?>
<script>

    const needHelpMenuData = <?= CUtil::PhpToJSObject(Menu::getMenu())?> ;
    //TODO по идее, теперь в layout надо дернуть компонент local/src/components/main/links.vue и будет збс
</script>

<?php
Asset::getInstance()->addJs(SITE_TEMPLATE_PATH . '/user_time_zone.js');
Asset::getInstance()->addJs(SITE_TEMPLATE_PATH . '/additionally.js');

$APPLICATION->IncludeComponent(
    "beta.enplus:user.header",
    "vue",
    []
);

$APPLICATION->IncludeComponent(
    "beta.enplus:city.switcher",
    "vue",
    []
);

$APPLICATION->IncludeComponent(
    'bitrix:menu',
    '',
    [
        'ROOT_MENU_TYPE' => 'enplus_top',
        'MAX_LEVEL' => '2',
        'USE_EXT' => 'Y',
    ]
);
/**
 * @var $groupID
 * @var $USER
 */
if (($USER->IsAuthorized()) && (!(new UserService())->isUserInGroup($USER->GetID(), APPLICATIONS_STORE_GROUP))) {
    $APPLICATION->IncludeComponent(
        'bitrix:menu',
        'aside_vue',
        [
            'ROOT_MENU_TYPE' => 'services_menu',
            'TITLE' => 'Сервисы',
            'VUE_VAR_NAME' => 'serviceMenuData',
        ]
    );
}
?>
<?
$visiblyNotifyEnter = $APPLICATION->IncludeComponent(
    'adict.enplus:notify.enter',
    '',
    []
);
if ($visiblyNotifyEnter === false) {
    $APPLICATION->IncludeComponent(
        'adict.enplus:banners.events.enter',
        '',
        []
    );
}
?>

<!-- LEGACY MODALS -->
<template data-template-target="modals">
    <div class="modal modal--preload modal--help">
        <div class="modal__wrapper">
            <div class="modal__overlay"></div>
            <div class="modal__content">
                <div class="section section--help">
                    <?php
                    $APPLICATION->IncludeComponent(
                        'bitrix:menu',
                        'aside',
                        [
                            'ROOT_MENU_TYPE' => 'bottom',
                            'TITLE' => 'Нужна помощь?',
                            'SUB_TITLE' => 'Задайте любой интересующий вас&nbsp;вопрос в одну из тематических служб'
                        ]
                    );
                    ?>
                </div>
                <button class="modal__close-btn btn-reset" type="button" aria-label="close modal window">
                    <svg width="17" height="17">
                        <use xlink:href="#icon-close"></use>
                    </svg>
                </button>
            </div>
        </div>
    </div>
    <div class="modal modal--preload modal--biz-portals">
        <div class="modal__wrapper">
            <div class="modal__overlay"></div>
            <div class="modal__content">
                <div class="section section--biz-portals">
                    <?php
                    $APPLICATION->IncludeComponent(
                        'bitrix:menu',
                        'aside',
                        [
                            'ROOT_MENU_TYPE' => 'biz-portals',
                            'TITLE' => 'Порталы бизнесов',
                            'SUB_TITLE' => 'Нажмите на интересующий Вас портал для перехода'
                        ]
                    );
                    ?>
                </div>
                <button class="modal__close-btn btn-reset" type="button" aria-label="close modal window">
                    <svg width="17" height="17">
                        <use xlink:href="#icon-close"></use>
                    </svg>
                </button>
            </div>
        </div>
    </div>
    <div class="modal modal--preload modal--digital-transformation">
        <div class="modal__wrapper">
            <div class="modal__overlay"></div>
            <div class="modal__content">
                <div class="section section--digital-transformation">
                    <?php
                    $APPLICATION->IncludeComponent(
                        'bitrix:menu',
                        'aside',
                        [
                            'ROOT_MENU_TYPE' => 'digital-transformation',
                            'TITLE' => 'Цифровая трансформация Эн+',
                            'SUB_TITLE' => ''
                        ]
                    );
                    ?>
                </div>
                <button class="modal__close-btn btn-reset" type="button" aria-label="close modal window">
                    <svg width="17" height="17">
                        <use xlink:href="#icon-close"></use>
                    </svg>
                </button>
            </div>
        </div>
    </div>
</template>
<?php
//popups
$APPLICATION->ShowViewContent('bottomPopups');
?>
<?php
$APPLICATION->IncludeComponent('beta.enplus:service.pass.order', '', []);
$APPLICATION->IncludeComponent('beta.enplus:service.office.supplies', '', []);
$APPLICATION->IncludeComponent('beta.enplus:service.send.correspondence', '', []);
$APPLICATION->IncludeComponent('beta.enplus:contact.us', ($APPLICATION->GetCurPage(false) === '/' ? 'data' : ''), []);
$APPLICATION->IncludeComponent('beta.enplus:notifications.settings', '', []);
$APPLICATION->IncludeComponent('beta.enplus:user.profile', '', [
    "SEF_FOLDER" => '/profile/'
]);
$APPLICATION->IncludeComponent('beta.enplus:form.submit.success.popup', '', []);
?>
<!-- LEGACY MODALS -->
<?php if ($USER->IsAuthorized()) { ?>
    <?php
    $APPLICATION->IncludeComponent(
        'enplus:personal.widgets',
        '',
        []
    );
    ?>
    <?php
    $APPLICATION->IncludeComponent(
        'beta.enplus:notification.header',
        '',
        []
    );
    ?>
<?php } ?>

<script>
    window.pageTitle = '<?= $APPLICATION->GetTitle('title') ?>';
</script>

<?php
//TODO: GMFY testing
use Adict\GMFY\VisibilityManager;
if (!$isGmfyStubsSown && VisibilityManager::isAccessUsedIsByModule()) {
    Asset::getInstance()->addJs('/local/templates/loodsen-2025/script_access_menu.js');
}

echo Asset::getInstance()->getJs(AssetShowTargetType::ALL);
$di = ServiceLocator::getInstance();
if ($di->has(DataProviderInterface::class)) {
    $dataProvider = $di->get(DataProviderInterface::class);
    $dataProvider->init();
}

echo CJSCore::GetCoreMessagesScript();
?>
</body>

<?php
if (!$is_inc_hermitage) {
    $APPLICATION->ShowHeadStrings();
}
$APPLICATION->ShowHeadScripts();
?>
<?php if ($is_inc_hermitage):?>
    <?php $APPLICATION->ShowPanel(); ?>
    <style>body {padding-top: 30px;} #bx-panel {position: fixed !important; top: 0; left: 0; right: 0; z-index: 999;} .redesign-main-layout__header-content {top: 30px;} .a-header__sublinks{top: 86px;}</style>
<?php endif;?>
</html>
