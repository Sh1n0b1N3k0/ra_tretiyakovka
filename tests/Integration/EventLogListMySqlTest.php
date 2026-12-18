<?php
declare(strict_types=1);

namespace Enplus\Tests\Integration;

use function Enplus\Tests\assertSame;
use function Enplus\Tests\Unit\eventLogRows;
use function Enplus\Tests\Unit\exerciseEventLogListAccess;
use function Enplus\Tests\Unit\exerciseEventLogListBehavior;
use function Enplus\Tests\Unit\exerciseEventLogListValidation;

function runEventLogListIntegrationTests(): int
{
    $tests = [
        'MySQL D7 pagination, tie-breaker, combined filters, MSK ranges and JSON match the contract' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            exerciseEventLogListBehavior();
            assertSame(7, count(eventLogRows($pdo)));
        },
        'MySQL invalid filters and pagination boundaries leave the event table unchanged' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            exerciseEventLogListValidation();
            assertSame([], eventLogRows($pdo));
        },
        'MySQL R1 denial writes eventlog.list AccessLog and R2 nested filters return exact totals' => static function (): void {
            $pdo = createMysqlConnection();
            resetMysqlSchema($pdo);
            exerciseEventLogListAccess($pdo);
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK EventLog list MySQL: {$name}\n";
    }

    return count($tests);
}
