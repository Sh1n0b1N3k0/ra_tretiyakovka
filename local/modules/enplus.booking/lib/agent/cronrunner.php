<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Agent;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Mail\Internal\EventTable;
use Closure;
use InvalidArgumentException;

final class CronRunner
{
    private const MODULE_ID = 'enplus.booking';
    private const DEFAULT_MAX_BATCHES = 40;

    private Closure $executeEvents;
    private Closure $hasPendingMail;

    public function __construct(?callable $executeEvents = null, ?callable $hasPendingMail = null)
    {
        $this->executeEvents = $executeEvents !== null
            ? Closure::fromCallable($executeEvents)
            : static fn() => \CEvent::ExecuteEvents();
        $this->hasPendingMail = $hasPendingMail !== null
            ? Closure::fromCallable($hasPendingMail)
            : static fn(): bool => EventTable::getCount(['=SUCCESS_EXEC' => 'N']) > 0;
    }

    public function run(string $operation): array
    {
        date_default_timezone_set('Europe/Moscow');

        switch ($operation) {
            case 'notifications':
                NotificationAgent::run();
                $mailBatches = $this->drainMail();
                break;
            case 'overdue':
                OverdueAgent::run();
                $mailBatches = $this->drainMail();
                break;
            case 'all':
                NotificationAgent::run();
                OverdueAgent::run();
                $mailBatches = $this->drainMail();
                break;
            case 'mail_drain':
                $mailBatches = $this->drainMail();
                break;
            default:
                throw new InvalidArgumentException('Unknown cron operation: ' . $operation);
        }

        return [
            'operation' => $operation,
            'status' => 'completed',
            'mail_batches' => $mailBatches,
        ];
    }

    private function drainMail(): int
    {
        $maxBatches = (int)Option::get(
            self::MODULE_ID,
            'mail_cron_max_batches',
            self::DEFAULT_MAX_BATCHES
        );
        if ($maxBatches <= 0) {
            $maxBatches = self::DEFAULT_MAX_BATCHES;
        }

        $executed = 0;
        while ($executed < $maxBatches && ($this->hasPendingMail)()) {
            ($this->executeEvents)();
            $executed++;
        }

        return $executed;
    }
}
