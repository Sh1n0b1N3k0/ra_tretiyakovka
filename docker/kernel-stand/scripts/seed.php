<?php
declare(strict_types=1);

use Beta\Enplus\Booking\Access\BookingAccessPolicy;
use Beta\Enplus\Booking\Model\AccessLogTable;
use Beta\Enplus\Booking\Model\BookingTable;
use Beta\Enplus\Booking\Model\CardStockTable;
use Beta\Enplus\Booking\Model\ClosedDateTable;
use Beta\Enplus\Booking\Model\EventLogTable;
use Beta\Enplus\Booking\Service\AvailabilityService;
use Bitrix\Main\Config\Option;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\GroupTable;
use Bitrix\Main\Loader;
use Bitrix\Main\ModuleManager;
use Bitrix\Main\Type\Date;
use Bitrix\Main\Type\DateTime;

$_SERVER['DOCUMENT_ROOT'] = '/opt/www';
$_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/';
$_SERVER['SCRIPT_NAME'] = $_SERVER['SCRIPT_NAME'] ?? '/stand-seed.php';
$_SERVER['PHP_SELF'] = $_SERVER['PHP_SELF'] ?? '/stand-seed.php';
$httpHost = 'localhost:' . (getenv('STAND_HTTP_PORT') ?: '8588');
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? $httpHost;
$_SERVER['SERVER_NAME'] = $_SERVER['SERVER_NAME'] ?? 'localhost';

if (!defined('B_PROLOG_INCLUDED')) {
    require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';
}

date_default_timezone_set('Europe/Moscow');

$moduleId = 'enplus.booking';

$requireEnv = static function (string $name): string {
    $value = getenv($name);
    if (!is_string($value) || $value === '') {
        throw new RuntimeException('Missing required env variable: ' . $name);
    }
    return $value;
};

$assertResult = static function ($result, string $context): void {
    if (method_exists($result, 'isSuccess') && !$result->isSuccess()) {
        throw new RuntimeException($context . ': ' . implode('; ', $result->getErrorMessages()));
    }
};

$siteObj = new \CSite();
$csiteResult = $siteObj->Update('s1', [
    'NAME' => 'Стенд бронирования',
    'SITE_NAME' => 'Стенд бронирования',
    'CHARSET' => 'UTF-8',
    'SERVER_NAME' => $httpHost,
    'EMAIL' => 'default@example.test',
    'LANGUAGE_ID' => 'ru',
    'ACTIVE' => 'Y',
    'DIR' => '/',
]);
if ($csiteResult !== true) {
    throw new RuntimeException('CSite::Update failed: ' . (string)($siteObj->LAST_ERROR ?? ''));
}
Option::set('main', 'email_from', 'default@example.test');
Option::set('main', 'server_name', $httpHost);
Option::set('main', 'site_name', 'Стенд бронирования');

require_once $_SERVER['DOCUMENT_ROOT'] . '/local/modules/enplus.booking/install/index.php';
$installer = new \enplus_booking();
if (!ModuleManager::isModuleInstalled($moduleId)) {
    if ($installer->DoInstall() !== true) {
        throw new RuntimeException('enplus_booking::DoInstall failed');
    }
} else {
    Loader::includeModule($moduleId);
    $installer->InstallDB();
    $installer->InstallAgents();
    $installer->InstallMailEvents();
}
if (!Loader::includeModule($moduleId)) {
    throw new RuntimeException('Loader::includeModule(enplus.booking) returned false');
}

foreach ([
    BookingTable::class,
    CardStockTable::class,
    ClosedDateTable::class,
    AccessLogTable::class,
    EventLogTable::class,
] as $modelClass) {
    $modelClass::getCount();
}

$policyFromLocator = ServiceLocator::getInstance()->get(BookingAccessPolicy::class);
if (!$policyFromLocator instanceof BookingAccessPolicy) {
    throw new RuntimeException('BookingAccessPolicy not resolved from ServiceLocator');
}
$availabilityFromLocator = ServiceLocator::getInstance()->get(AvailabilityService::class);
if (!$availabilityFromLocator instanceof AvailabilityService) {
    throw new RuntimeException('AvailabilityService not resolved from ServiceLocator');
}

$findOrCreateGroup = static function (string $name): int {
    $row = GroupTable::getRow(['filter' => ['=NAME' => $name], 'select' => ['ID']]);
    if ($row !== null) {
        return (int)$row['ID'];
    }
    $res = GroupTable::add(['NAME' => $name, 'ACTIVE' => 'Y', 'DESCRIPTION' => 'Local stand fixture group']);
    if (!$res->isSuccess()) {
        throw new RuntimeException('GroupTable::add failed: ' . implode('; ', $res->getErrorMessages()));
    }
    return (int)$res->getId();
};

$r1GroupId = $findOrCreateGroup('Enplus Stand R1');
$r2GroupId = $findOrCreateGroup('Enplus Stand R2');

$createOrUpdateUser = static function (
    string $login,
    string $email,
    string $password,
    string $name,
    string $lastName,
    array $groupIds,
    string $company,
    string $position
): int {
    $existing = \CUser::GetList($by = 'id', $order = 'asc', ['LOGIN' => $login])->Fetch();
    $fields = [
        'ACTIVE' => 'Y',
        'EMAIL' => $email,
        'NAME' => $name,
        'LAST_NAME' => $lastName,
        'WORK_COMPANY' => $company,
        'WORK_POSITION' => $position,
        'GROUP_ID' => array_values(array_unique(array_merge([2], $groupIds))),
    ];
    $cu = new \CUser();
    if (is_array($existing) && strtoupper((string)$existing['LOGIN']) === strtoupper($login)) {
        $id = (int)$existing['ID'];
        $fields['PASSWORD'] = $password;
        $fields['CONFIRM_PASSWORD'] = $password;
        $ok = $cu->Update($id, $fields);
        if ($ok !== true) {
            throw new RuntimeException('CUser::Update failed for ' . $login . ': ' . (string)$cu->LAST_ERROR);
        }
    }
    if (!isset($id)) {
        $fields['LOGIN'] = $login;
        $fields['PASSWORD'] = $password;
        $fields['CONFIRM_PASSWORD'] = $password;
        $id = (int)$cu->Add($fields);
        if ($id <= 0) {
            throw new RuntimeException('CUser::Add failed for ' . $login . ': ' . (string)$cu->LAST_ERROR);
        }
    }

    $syncCode = '$_SERVER["DOCUMENT_ROOT"]="/opt/www"; $_SERVER["HTTP_HOST"]=' . var_export($httpHost, true) . '; '
        . 'require "/opt/www/bitrix/modules/main/include/prolog_before.php"; '
        . '\\CAccess::RecalculateForUser(' . (int)$id . ', "group"); '
        . '(new \\CAccess())->UpdateCodes(["USER_ID" => ' . (int)$id . ']);';
    exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($syncCode) . ' 2>&1', $syncOut, $syncRc);
    if ($syncRc !== 0) {
        throw new RuntimeException('CAccess sync failed for ' . $login . ': ' . implode("\n", $syncOut));
    }

    return $id;
};

$passwordR1 = $requireEnv('STAND_R1_PASSWORD');
$passwordR2 = $requireEnv('STAND_R2_PASSWORD');

$r1Id = $createOrUpdateUser('r1user', 'r1@example.test', $passwordR1, 'Иван', 'Тестов', [$r1GroupId], 'Enplus Local', 'Менеджер');
$r1bId = $createOrUpdateUser('r1second', 'r1_second@example.test', $passwordR1, 'Пётр', 'Второй', [$r1GroupId], 'Enplus Local', 'Специалист');
$r2Id = $createOrUpdateUser('r2admin', 'r2@example.test', $passwordR2, 'Анна', 'Админ', [$r2GroupId], 'Enplus Local', 'Администратор выдачи');

Option::set('statistic', 'DEFENCE_ON', 'N');
Option::set('main', 'agents_use_crontab', 'Y');
Option::set($moduleId, 'access_r2_group_ids', (string)$r2GroupId);
Option::set($moduleId, 'login_page_url', '/booking/login.php');
Option::set($moduleId, 'login_redirect_param', 'redirect');
Option::set($moduleId, 'contact_name', 'Ответственный Тестовый');
Option::set($moduleId, 'contact_email', 'contact@example.test');
Option::set($moduleId, 'backup_email', 'backup@example.test');
Option::set($moduleId, 'issue_location', 'Тестовый пункт выдачи');
Option::set($moduleId, 'return_location', 'Тестовый пункт возврата');

$defaults = [];
require $_SERVER['DOCUMENT_ROOT'] . '/local/modules/enplus.booking/default_option.php';
$defaults = $enplus_booking_default_option ?? [];
foreach (['limit_max_cards', 'limit_horizon_days', 'limit_active_bookings', 'limit_form_timeout', 'limit_deadline_hour', 'return_deadline_hour'] as $limitKey) {
    if (isset($defaults[$limitKey]) && (int)Option::get($moduleId, $limitKey, 0) <= 0) {
        Option::set($moduleId, $limitKey, $defaults[$limitKey]);
    }
}

$today = new \DateTimeImmutable('today', new \DateTimeZone('Europe/Moscow'));
$stockCreated = 0;
for ($i = 0; $i <= 31; $i++) {
    $d = $today->modify('+' . $i . ' days');
    $dateStr = $d->format('Y-m-d');
    $dateObj = new Date($dateStr, 'Y-m-d');
    $existing = CardStockTable::getRow([
        'filter' => ['=STOCK_DATE' => $dateObj],
        'select' => ['ID'],
    ]);
    if ($existing !== null) {
        continue;
    }
    $res = CardStockTable::add([
        'STOCK_DATE' => $dateObj,
        'TOTAL' => 10,
        'RESERVED' => 0,
        'AVAILABLE' => 10,
        'UPDATED_AT' => new DateTime(),
    ]);
    $assertResult($res, 'CardStockTable::add ' . $dateStr);
    $stockCreated++;
}

$closedCreated = 0;
foreach ([4, 11] as $offset) {
    $dateStr = $today->modify('+' . $offset . ' days')->format('Y-m-d');
    $dateObj = new Date($dateStr, 'Y-m-d');
    $existing = ClosedDateTable::getRow(['filter' => ['=CLOSED_DATE' => $dateObj], 'select' => ['ID']]);
    if ($existing !== null) {
        continue;
    }
    $res = ClosedDateTable::add([
        'CLOSED_DATE' => $dateObj,
        'SOURCE' => 'manual',
        'NOTE' => 'Seed fixture closed date',
    ]);
    $assertResult($res, 'ClosedDateTable::add ' . $dateStr);
    $closedCreated++;
}

$mailTypes = [];
$typeRes = \CEventType::GetList(['LID' => 'ru'], 'id', 'asc');
while ($type = $typeRes->Fetch()) {
    if (str_starts_with((string)$type['EVENT_NAME'], 'ENPLUS_')) {
        $mailTypes[] = $type['EVENT_NAME'];
    }
}
$mailTemplates = [];
$msgRes = \CEventMessage::GetList('id', 'asc', ['SITE_ID' => 's1']);
while ($msg = $msgRes->Fetch()) {
    if (str_starts_with((string)$msg['EVENT_NAME'], 'ENPLUS_')) {
        $mailTemplates[$msg['EVENT_NAME']] = ($msg['ACTIVE'] ?? '') === 'Y';
    }
}

$agents = [];
$agentRes = \CAgent::GetList(['id' => 'asc'], ['MODULE_ID' => $moduleId]);
while ($agent = $agentRes->Fetch()) {
    $agents[] = ['ID' => $agent['ID'], 'NAME' => $agent['NAME'], 'NEXT_EXEC' => $agent['NEXT_EXEC'], 'AGENT_INTERVAL' => $agent['AGENT_INTERVAL']];
}

$accessChecks = [];
foreach (['r1' => $r1Id, 'r2' => $r2Id] as $roleKey => $uid) {
    $um = \Beta\Enplus\Booking\Access\Model\UserModel::createFromId($uid);
    $accessChecks[$roleKey] = [
        'userId' => $uid,
        'isAdmin' => $um->isAdmin(),
        'hasR2GroupCode' => in_array('G' . $r2GroupId, $um->getAccessCodes(), true),
        'canBookCreate' => $policyFromLocator->can($um, \Beta\Enplus\Booking\Access\ActionDictionary::ACTION_BOOKING_CREATE),
        'canAdminWorkspace' => $policyFromLocator->can($um, \Beta\Enplus\Booking\Access\ActionDictionary::ACTION_ADMIN_WORKSPACE),
        'canNsiView' => $policyFromLocator->can($um, \Beta\Enplus\Booking\Access\ActionDictionary::ACTION_NSI_VIEW),
    ];
}

echo json_encode([
    'moduleInstalled' => ModuleManager::isModuleInstalled($moduleId),
    'groups' => ['r1' => $r1GroupId, 'r2' => $r2GroupId],
    'users' => ['r1user' => $r1Id, 'r1second' => $r1bId, 'r2admin' => $r2Id],
    'stockAdded' => $stockCreated,
    'closedAdded' => $closedCreated,
    'mailTypes' => $mailTypes,
    'mailTemplates' => $mailTemplates,
    'agents' => $agents,
    'accessChecks' => $accessChecks,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
