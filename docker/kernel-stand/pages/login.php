<?php
declare(strict_types=1);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');

global $USER;

$error = '';
$target = (string)($_REQUEST['redirect'] ?? '/booking/');
if (!str_starts_with($target, '/') || str_starts_with($target, '//')) {
    $target = '/booking/';
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['enplus_stand_login'])) {
    if (!check_bitrix_sessid()) {
        $error = 'Invalid sessid';
    } else {
        $login = (string)($_POST['USER_LOGIN'] ?? '');
        $password = (string)($_POST['USER_PASSWORD'] ?? '');
        $result = $USER->Login($login, $password, 'N');
        if ($result === true) {
            LocalRedirect($target);
        }
        $error = is_array($result) ? (string)($result['MESSAGE'] ?? 'Login failed') : 'Login failed';
        if ($error === '') {
            $error = 'Login failed';
        }
    }
}

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php');
global $APPLICATION;
$APPLICATION->SetTitle('Вход на локальный стенд');
require __DIR__ . '/_nav.php';
?>
<h1>Вход на локальный стенд</h1>
<?php if ($error !== ''): ?>
    <p role="alert" style="color:#b00020;"><?= htmlspecialcharsbx($error) ?></p>
<?php endif; ?>
<form method="post" action="/booking/login.php">
    <input type="hidden" name="enplus_stand_login" value="1">
    <input type="hidden" name="redirect" value="<?= htmlspecialcharsbx($target) ?>">
    <input type="hidden" name="sessid" value="<?= bitrix_sessid() ?>">
    <p><label>Логин: <input type="text" name="USER_LOGIN" value="<?= htmlspecialcharsbx((string)($_POST['USER_LOGIN'] ?? 'r1user')) ?>" size="24"></label></p>
    <p><label>Пароль: <input type="password" name="USER_PASSWORD" value="" size="24"></label></p>
    <p><button type="submit" class="a-button a-button--accent a-button--medium">Войти</button></p>
</form>
<?php require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php'); ?>
