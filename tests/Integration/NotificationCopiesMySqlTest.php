<?php
declare(strict_types=1);

namespace Enplus\Tests\Integration;

use function Enplus\Tests\Unit\exerciseNotificationCopiesLifecycle;
use function Enplus\Tests\Unit\exerciseNotificationCopyFailures;
use function Enplus\Tests\Unit\exerciseNotificationInvalidCopyConfiguration;
use function Enplus\Tests\Unit\exerciseNotificationT03Copies;

function runNotificationCopiesIntegrationTests(): int
{
    $tests = [
        'MySQL T01/T02 copies use all recipients and an updated Option list on the next valid trigger' => static function (): void {
            $pdo = createMysqlConnection();
            resetNotificationMysqlSchema($pdo);
            exerciseNotificationCopiesLifecycle($pdo);
        },
        'MySQL partial copy errors preserve committed primary markers and primary errors send no copies' => static function (): void {
            $pdo = createMysqlConnection();
            resetNotificationMysqlSchema($pdo);
            exerciseNotificationCopyFailures($pdo);
        },
        'MySQL scheduled T03 copies continue after recipient failure and dedup on rerun' => static function (): void {
            $pdo = createMysqlConnection();
            resetNotificationMysqlSchema($pdo);
            exerciseNotificationT03Copies($pdo);
        },
        'MySQL malformed copy configuration cannot roll back primary or sent marker' => static function (): void {
            $pdo = createMysqlConnection();
            resetNotificationMysqlSchema($pdo);
            exerciseNotificationInvalidCopyConfiguration($pdo);
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Notification copies MySQL: {$name}\n";
    }

    return count($tests);
}
