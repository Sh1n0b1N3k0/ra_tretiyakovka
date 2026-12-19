<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Controller\EventLogController;
use Beta\Enplus\Booking\Model\EventLogTable;
use Bitrix\Main\Access\Model\UserModel;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Context;
use Bitrix\Main\Engine\ActionFilter\Authentication;
use Bitrix\Main\Engine\ActionFilter\HttpMethod;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Routing\RoutingConfigurator;
use Bitrix\Main\Type\DateTime;
use DateTimeZone;
use PDO;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;
use function Enplus\Tests\expectException;

function eventListController(int $userId): EventLogController
{
    $controller = new EventLogController();
    $controller->setCurrentUser(new CurrentUser($userId));

    return $controller;
}

function addEventListFixture(
    string $timestamp,
    string $operation,
    string $entityType,
    int $entityId,
    int $actorId,
    string $actorRole,
    ?array $old,
    ?array $new
): int {
    $result = EventLogTable::add([
        'TIMESTAMP' => new DateTime($timestamp, new DateTimeZone('Europe/Moscow')),
        'ACTOR_ID' => $actorId,
        'ACTOR_ROLE' => $actorRole,
        'ENTITY_TYPE' => $entityType,
        'ENTITY_ID' => $entityId,
        'OPERATION' => $operation,
        'OLD_DATA' => $old === null ? null : json_encode($old, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        'NEW_DATA' => $new === null ? null : json_encode($new, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
    ]);
    assertTrue($result->isSuccess());

    return $result->getId();
}

function seedEventLogListFixtures(): array
{
    return [
        'create' => addEventListFixture(
            '2026-12-15 09:00:00',
            'create',
            'booking',
            10,
            200,
            'R1',
            null,
            ['STATUS' => 'new', 'password' => '[redacted]', 'nested' => ['api_token' => '[redacted]']]
        ),
        'issue' => addEventListFixture(
            '2026-12-16 00:00:00',
            'issue',
            'booking',
            10,
            100,
            'R2',
            ['STATUS' => 'new'],
            ['STATUS' => 'issued']
        ),
        'update' => addEventListFixture(
            '2026-12-16 12:00:00',
            'update',
            'booking',
            11,
            200,
            'R1',
            ['CARD_QTY' => 1],
            ['CARD_QTY' => 2]
        ),
        'stock' => addEventListFixture(
            '2026-12-16 12:00:00',
            'stock_edit',
            'stock',
            20,
            100,
            'R2',
            ['TOTAL' => 10],
            ['TOTAL' => 12]
        ),
        'close' => addEventListFixture(
            '2026-12-16 23:59:59',
            'close',
            'booking',
            10,
            100,
            'R2',
            ['STATUS' => 'issued'],
            ['STATUS' => 'closed']
        ),
        'archive' => addEventListFixture(
            '2026-12-17 00:00:00',
            'archive',
            'booking',
            12,
            0,
            'system',
            ['STATUS' => 'new'],
            ['STATUS' => 'archived']
        ),
        'restore' => addEventListFixture(
            '2026-12-17 08:30:00',
            'restore',
            'booking',
            12,
            100,
            'R2',
            ['STATUS' => 'archived'],
            ['STATUS' => 'new']
        ),
    ];
}

function assertEventListIds(array $expectedIds, array $parameters): array
{
    $result = eventLogService()->getList($parameters);
    assertSame($expectedIds, array_column($result['items'], 'id'));
    assertSame(count($expectedIds), $result['total']);

    return $result;
}

function exerciseEventLogListBehavior(): void
{
    $ids = seedEventLogListFixtures();
    $descending = [
        $ids['restore'],
        $ids['archive'],
        $ids['close'],
        $ids['stock'],
        $ids['update'],
        $ids['issue'],
        $ids['create'],
    ];

    $first = eventLogService()->getList(['page' => 1, 'limit' => 3]);
    assertSame(array_slice($descending, 0, 3), array_column($first['items'], 'id'));
    assertSame(['total' => 7, 'page' => 1, 'limit' => 3], [
        'total' => $first['total'], 'page' => $first['page'], 'limit' => $first['limit'],
    ]);
    $second = eventLogService()->getList(['page' => '2', 'limit' => '3']);
    assertSame(array_slice($descending, 3, 3), array_column($second['items'], 'id'));
    assertSame([$ids['stock'], $ids['update']], array_column(array_slice($second['items'], 0, 2), 'id'));
    $third = eventLogService()->getList(['page' => 3, 'limit' => 3]);
    assertSame([$ids['create']], array_column($third['items'], 'id'));
    $outside = eventLogService()->getList(['page' => 4, 'limit' => 3]);
    assertSame([], $outside['items']);
    assertSame(7, $outside['total']);
    assertSame(4, $outside['page']);

    assertEventListIds([$ids['stock']], ['operation' => 'stock_edit']);
    assertEventListIds([
        $ids['restore'], $ids['archive'], $ids['close'], $ids['update'], $ids['issue'], $ids['create'],
    ], ['entity_type' => 'booking']);
    assertEventListIds([$ids['stock']], ['entity_type' => 'stock', 'entity_id' => 20]);
    assertEventListIds([$ids['restore'], $ids['close'], $ids['stock'], $ids['issue']], ['actor_id' => 100]);
    assertEventListIds([$ids['archive']], ['actor_id' => '0']);
    assertEventListIds([
        $ids['close'], $ids['stock'], $ids['update'], $ids['issue'],
    ], ['date_from' => '2026-12-16', 'date_to' => '2026-12-16']);
    assertEventListIds([$ids['restore'], $ids['archive']], ['date_from' => '2026-12-17']);
    assertEventListIds([$ids['create']], ['date_to' => '2026-12-15']);
    assertEventListIds([$ids['issue']], [
        'operation' => 'issue',
        'entity_type' => 'booking',
        'entity_id' => '10',
        'actor_id' => '100',
        'date_from' => '2026-12-16',
        'date_to' => '2026-12-16',
    ]);
    assertEventListIds([], ['operation' => 'issue', 'entity_type' => 'stock']);

    $created = assertEventListIds([$ids['create']], ['operation' => 'create'])['items'][0];
    assertSame([
        'id', 'timestamp', 'operation', 'entity_type', 'entity_id',
        'actor_id', 'actor_role', 'old_data', 'new_data',
    ], array_keys($created));
    assertSame('2026-12-15T09:00:00+03:00', $created['timestamp']);
    assertSame(200, $created['actor_id']);
    assertSame('R1', $created['actor_role']);
    assertSame(10, $created['entity_id']);
    assertSame('booking', $created['entity_type']);
    assertSame(null, $created['old_data']);
    assertSame('[redacted]', $created['new_data']['password']);
    assertSame('[redacted]', $created['new_data']['nested']['api_token']);
}

function exerciseEventLogListValidation(): void
{
    $cases = [
        ['parameters' => ['operation' => 'unknown'], 'error' => 'INVALID_OPERATION'],
        ['parameters' => ['operation' => ['create']], 'error' => 'INVALID_OPERATION'],
        ['parameters' => ['entity_type' => 'closed_date'], 'error' => 'INVALID_ENTITY_TYPE'],
        ['parameters' => ['entity_id' => 0], 'error' => 'INVALID_ENTITY_ID'],
        ['parameters' => ['entity_id' => -1], 'error' => 'INVALID_ENTITY_ID'],
        ['parameters' => ['entity_id' => '1.5'], 'error' => 'INVALID_ENTITY_ID'],
        ['parameters' => ['actor_id' => -1], 'error' => 'INVALID_ACTOR_ID'],
        ['parameters' => ['actor_id' => []], 'error' => 'INVALID_ACTOR_ID'],
        ['parameters' => ['date_from' => '2026-02-30'], 'error' => 'INVALID_DATE_FILTER'],
        ['parameters' => ['date_to' => '16.12.2026'], 'error' => 'INVALID_DATE_FILTER'],
        ['parameters' => ['date_from' => '2026-12-17', 'date_to' => '2026-12-16'], 'error' => 'INVALID_DATE_RANGE'],
        ['parameters' => ['page' => 0], 'error' => 'INVALID_PAGE'],
        ['parameters' => ['page' => -1], 'error' => 'INVALID_PAGE'],
        ['parameters' => ['page' => '1.5'], 'error' => 'INVALID_PAGE'],
        ['parameters' => ['page' => (string)PHP_INT_MAX, 'limit' => 100], 'error' => 'INVALID_PAGE'],
        ['parameters' => ['limit' => 0], 'error' => 'INVALID_LIMIT'],
        ['parameters' => ['limit' => -1], 'error' => 'INVALID_LIMIT'],
        ['parameters' => ['limit' => 101], 'error' => 'INVALID_LIMIT'],
        ['parameters' => ['limit' => 'many'], 'error' => 'INVALID_LIMIT'],
    ];

    foreach ($cases as $case) {
        $exception = expectException(
            static fn(): array => eventLogService()->getList($case['parameters']),
            \InvalidArgumentException::class
        );
        assertSame($case['error'], $exception->getMessage());
    }
}

function exerciseEventLogListAccess(PDO $pdo): void
{
    $ids = seedEventLogListFixtures();
    UserModel::$administrators = [100 => true, 200 => false];
    UserModel::$accessCodes = [];
    $_SERVER['REMOTE_ADDR'] = '192.0.2.137';
    $_SERVER['HTTP_USER_AGENT'] = 'EventLogListTest/1.0';
    $before = eventLogRows($pdo);

    $exception = expectException(static fn(): array => eventListController(200)->listAction(), AccessDeniedException::class);
    assertSame(403, $exception->getCode());
    assertSame(403, Context::getCurrent()->getResponse()->status);
    $log = $pdo->query('SELECT * FROM b_enplus_access_log')->fetch();
    assertSame(200, (int)$log['USER_ID']);
    assertSame('eventlog.list', $log['ENDPOINT']);
    assertSame('192.0.2.137', $log['IP']);
    assertSame('EventLogListTest/1.0', $log['USER_AGENT']);
    assertSame($before, eventLogRows($pdo));

    $response = eventListController(100)->listAction(
        page: '1',
        limit: '1',
        filters: [
            'entity_type' => 'booking',
            'entity_id' => 10,
            'actor_id' => 100,
            'date_from' => '2026-12-16',
            'date_to' => '2026-12-16',
        ]
    );
    assertSame([$ids['close']], array_column($response['items'], 'id'));
    assertSame(2, $response['total']);
    assertSame(1, $response['page']);
    assertSame(1, $response['limit']);
    assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM b_enplus_access_log')->fetchColumn());
}

function runEventLogListUnitTests(): int
{
    $tests = [
        'D7 list has deterministic timestamp/ID pagination, all filters, date boundaries and redacted JSON' => static function (): void {
            createSqliteConnection();
            exerciseEventLogListBehavior();
        },
        'invalid filters, ranges and unsafe page/limit values are rejected without reads or writes' => static function (): void {
            $pdo = createSqliteConnection();
            exerciseEventLogListValidation();
            assertSame([], eventLogRows($pdo));
        },
        'R1 gets 403 with eventlog.list AccessLog and R2 can use AJAX nested filters' => static function (): void {
            $pdo = createSqliteConnection();
            exerciseEventLogListAccess($pdo);
        },
        'production GET events route and eventlog.list read filters are registered without export' => static function (): void {
            createSqliteConnection();
            $routes = new RoutingConfigurator();
            require dirname(__DIR__, 2) . '/local/modules/enplus.booking/routes.php';

            $route = $routes->namedRoutes['enplus.booking.eventlog.list'] ?? null;
            assertTrue($route !== null);
            assertSame('GET', $route->method);
            assertSame('/booking/api/v1/events', $route->uri);
            assertSame([EventLogController::class, 'list'], $route->controllerTarget());
            assertTrue(!isset($routes->namedRoutes['enplus.booking.eventlog.export']));
            $filters = (new EventLogController())->configureActions()['list']['prefilters'];
            assertSame(3, count($filters));
            assertTrue($filters[1] instanceof Authentication);
            assertTrue($filters[2] instanceof HttpMethod);
            assertSame(['GET', 'POST'], $filters[2]->methods);
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK EventLog list unit: {$name}\n";
    }

    return count($tests);
}
