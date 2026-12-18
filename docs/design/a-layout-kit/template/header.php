<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) {
	die();
}
/**
 * @var CMain $APPLICATION
 */
global $APPLICATION, $USER;

use Bitrix\Main\Page\Asset;
use Bitrix\Main\Page\AssetShowTargetType;
use \Beta\Enplus\Helper\BrowserHelper;

/**
 * @var CUser $USER
 */

BrowserHelper::checkIsBrowserIe();

$assets = Asset::getInstance();
$assets->addCss(SITE_TEMPLATE_PATH . '/style.css', true);

// Asset::getInstance()->addJs('https://cdn.ravenjs.com/3.26.2/raven.min.js');

$assets->addJs('/local/runtime/script.js', true);
$assets->addJs('/local/vendors/script.js', true);

$assets->addJs(SITE_TEMPLATE_PATH . '/script.js', true);

CJSCore::Init(['jquery3']);
use Adict\Services\UserService;

$is_inc_hermitage = ($USER->IsAdmin() || CSite::InGroup([6,8]));
if ($is_inc_hermitage) {
	$assets->addJs("/bitrix/js/main/utils.js");
	CJSCore::Init(['jquery3', 'jquery', 'translit', 'jsUtils']);
}
?>
<!DOCTYPE html>
<html lang="<?= LANGUAGE_ID ?>">

<head>
	<meta charset="<?= SITE_CHARSET ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<meta http-equiv="X-UA-Compatible" content="ie=edge">
	<link rel="apple-touch-icon" sizes="180x180" href="<?= SITE_TEMPLATE_PATH; ?>/favicon/apple-touch-icon.png">
	<link rel="icon" type="image/png" sizes="32x32" href="<?= SITE_TEMPLATE_PATH; ?>/favicon/favicon-32x32.png">
	<link rel="icon" type="image/png" sizes="16x16" href="<?= SITE_TEMPLATE_PATH; ?>/favicon/favicon-16x16.png">
	<link href="<?= SITE_TEMPLATE_PATH; ?>/favicon/site.webmanifest" rel="manifest" crossorigin="use-credentials">
	<link rel="mask-icon" href="<?= SITE_TEMPLATE_PATH; ?>/favicon/safari-pinned-tab.svg" color="#ff931a">
	<link href="<?= SITE_TEMPLATE_PATH; ?>/favicon/favicon.ico" rel="shortcut icon">
	<meta name="msapplication-TileColor" content="#da532c">
	<meta content="<?= SITE_TEMPLATE_PATH; ?>/favicon/browserconfig.xml" name="msapplication-config">
	<meta name="theme-color" content="#ffffff">
	<!--    <link href="/bitrix/css/main/font-awesome.css" type="text/css"  rel="stylesheet" />-->

<style>
.password-popup ~ .fs-toolbar-btn.fslightbox-toolbar-button.fslightbox-flex-centered,
.a-media-gallery-item ~ .fs-toolbar-btn.fslightbox-toolbar-button.fslightbox-flex-centered {
    display: none;
}
</style>

	<!-- Matomo -->
	<script>
		var _paq = window._paq = window._paq || [];
		/* tracker methods like "setCustomDimension" should be called before "trackPageView" */
		_paq.push(['trackPageView']);
		_paq.push(['enableLinkTracking']);
		(function() {
			var u = "https://matomo.rusal.ru/";
			_paq.push(['setTrackerUrl', u + 'matomo.php']);
			_paq.push(['setSiteId', '5']);
			var d = document,
				g = d.createElement('script'),
				s = d.getElementsByTagName('script')[0];
			g.async = true;
			g.src = u + 'matomo.js';
			s.parentNode.insertBefore(g, s);
		})();
	</script>
	<!-- End Matomo Code -->
    <script>
        const volunteeringUser = <?= json_encode((new UserService())->isUserInGroup($USER->GetID(), APPLICATIONS_STORE_GROUP)) ?>;
    </script>
	<?php $APPLICATION->ShowMeta("keywords"); ?>
	<?php $APPLICATION->ShowMeta("description"); ?>
	<?php $APPLICATION->AddBufferContent([$assets, 'getCss'], AssetShowTargetType::TEMPLATE_PAGE); ?>
	<title><?php $APPLICATION->ShowTitle(); ?></title>
	<?php
    $APPLICATION->ShowCSS();
	if ($is_inc_hermitage) {
		CJSCore::Init(["fx", "admin", "utils"]);
		$assets->addJs('/bitrix/js/main/hot_keys.min.js', true);
		$assets->addJs('/bitrix/js/fileman/sticker.min.js', true);
		$APPLICATION->ShowHeadStrings();
	}
	?>
</head>

<body>
<?php if ($USER->IsAuthorized()):?>
	<?php $APPLICATION->IncludeComponent("enplus:web.push", ".default", [
            "USERS" => []
        ]);?>
	<?php endif;?>
	<div style="display: none;">
        <?php require 'include/a-svg.php' ?>
		<?php require 'include/svg.php' ?>
	</div>
