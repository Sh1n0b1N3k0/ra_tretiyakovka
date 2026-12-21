<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Service;

use Beta\Enplus\Booking\Model\CardStockTable;
use Beta\Enplus\Booking\Mail\MailSettings;
use Beta\Enplus\Booking\Model\ClosedDateTable;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Mail\Event;
use Bitrix\Main\Type\DateTime;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class NsiService
{
    public const MODULE_ID = 'enplus.booking';

    private const MAX_STOCK_VALUE = 255;

    private const LIMIT_TYPES = [
        'limit_max_cards' => 'int',
        'limit_horizon_days' => 'int',
        'limit_active_bookings' => 'int',
        'limit_form_timeout' => 'int',
        'limit_deadline_hour' => 'int',
        'issue_window_start' => 'time',
        'issue_window_end' => 'time',
        'return_deadline_hour' => 'int',
        'contact_name' => 'string',
        'contact_email' => 'email',
        'backup_email' => 'email',
        'issue_location' => 'string',
        'return_location' => 'string',
        'vk_emails' => 'json_emails',
        'archive_days' => 'int',
    ];

    public function getStock(?string $dateFrom = null, ?string $dateTo = null): array
    {
        $filter = [];
        $dateFromValue = null;
        $dateToValue = null;

        if ($dateFrom !== null && $dateFrom !== '') {
            $dateFromValue = $this->validateDate($dateFrom);
            $filter['>=STOCK_DATE'] = OrmDate::date($dateFromValue);
        }

        if ($dateTo !== null && $dateTo !== '') {
            $dateToValue = $this->validateDate($dateTo);
            $filter['<=STOCK_DATE'] = OrmDate::date($dateToValue);
        }

        if ($dateFromValue !== null && $dateToValue !== null && $dateFromValue > $dateToValue) {
            throw new InvalidArgumentException('INVALID_DATE_RANGE');
        }

        $rows = CardStockTable::getList([
            'select' => ['ID', 'STOCK_DATE', 'TOTAL', 'RESERVED', 'AVAILABLE', 'UPDATED_AT'],
            'filter' => $filter,
            'order' => ['STOCK_DATE' => 'ASC'],
        ])->fetchAll();

        return array_map([$this, 'normalizeStockRow'], $rows);
    }

    public function getStockByDate(string $date): array
    {
        $items = $this->getStock($date, $date);

        if ($items === []) {
            throw new RuntimeException('STOCK_NOT_FOUND');
        }

        return $items[0];
    }

    public function updateStock(string $date, int $total, ?int $actorId = null): array
    {
        date_default_timezone_set('Europe/Moscow');

        $date = $this->validateDate($date);

        if ($total < 0 || $total > self::MAX_STOCK_VALUE) {
            throw new InvalidArgumentException('INVALID_TOTAL');
        }

        $connection = Application::getConnection();
        $connection->startTransaction();

        try {
            $row = CardStockTable::getRow([
                'select' => ['ID', 'STOCK_DATE', 'TOTAL', 'RESERVED', 'AVAILABLE'],
                'filter' => ['=STOCK_DATE' => OrmDate::date($date)],
            ]);

            $reserved = (int)($row['RESERVED'] ?? 0);

            if ($total < $reserved) {
                throw new InvalidArgumentException('TOTAL_BELOW_RESERVED');
            }

            $fields = [
                'TOTAL' => $total,
                'RESERVED' => $reserved,
                'AVAILABLE' => $total - $reserved,
                'UPDATED_AT' => new DateTime(),
            ];

            if ($row === null) {
                $fields['STOCK_DATE'] = OrmDate::date($date);
                $result = CardStockTable::add($fields);
            } else {
                $result = CardStockTable::update((int)$row['ID'], $fields);
            }

            $this->assertSuccess($result);
            $stored = CardStockTable::getRow([
                'select' => ['ID', 'STOCK_DATE', 'TOTAL', 'RESERVED', 'AVAILABLE', 'UPDATED_AT'],
                'filter' => ['=STOCK_DATE' => OrmDate::date($date)],
            ]);
            if ($stored === null) {
                throw new RuntimeException('STOCK_NOT_FOUND_AFTER_UPDATE');
            }
            $this->eventLogService()->log(
                'stock_edit',
                'stock',
                (int)$stored['ID'],
                $actorId ?? 0,
                $row,
                $stored
            );
            $connection->commitTransaction();
        } catch (Throwable $exception) {
            $connection->rollbackTransaction();
            throw $exception;
        }

        return $this->getStockByDate($date);
    }

    public function getClosedDates(): array
    {
        $rows = ClosedDateTable::getList([
            'select' => ['ID', 'CLOSED_DATE', 'SOURCE', 'NOTE'],
            'order' => ['CLOSED_DATE' => 'ASC'],
        ])->fetchAll();

        return array_map([$this, 'normalizeClosedDateRow'], $rows);
    }

    public function addClosedDate(string $date): array
    {
        date_default_timezone_set('Europe/Moscow');

        $date = $this->validateDate($date);
        $existing = $this->getClosedDateRow($date);

        if ($existing !== null) {
            return $this->normalizeClosedDateRow($existing);
        }

        $result = ClosedDateTable::add([
            'CLOSED_DATE' => OrmDate::date($date),
            'SOURCE' => 'manual',
            'CREATED_AT' => new DateTime(),
        ]);

        $this->assertSuccess($result);

        $created = $this->getClosedDateRow($date);

        if ($created === null) {
            throw new RuntimeException('CLOSED_DATE_CREATE_FAILED');
        }

        return $this->normalizeClosedDateRow($created);
    }

    public function deleteClosedDate(string $date): array
    {
        date_default_timezone_set('Europe/Moscow');

        $date = $this->validateDate($date);
        $existing = $this->getClosedDateRow($date);

        if ($existing === null) {
            return ['date' => $date];
        }

        $result = ClosedDateTable::delete((int)$existing['ID']);
        $this->assertSuccess($result);

        return ['date' => $date];
    }

    public function getLimits(): array
    {
        $limits = [];

        foreach (self::LIMIT_TYPES as $name => $type) {
            $value = Option::get(self::MODULE_ID, $name);

            $allowsEmpty = in_array(
                $name,
                ['contact_name', 'contact_email', 'backup_email', 'issue_location', 'return_location', 'vk_emails'],
                true
            );
            if (($value === null || $value === false || $value === '') && !$allowsEmpty) {
                throw new RuntimeException('LIMIT_NOT_CONFIGURED: ' . $name);
            }

            $limits[$name] = match ($type) {
                'int' => (int)$value,
                'email' => trim((string)$value),
                'json_emails' => $this->normalizeVkEmails($value),
                default => (string)$value,
            };
        }

        return $limits;
    }

    public function updateLimits(array $values): array
    {
        if ($values === []) {
            throw new InvalidArgumentException('EMPTY_LIMITS');
        }

        $unknown = array_diff(array_keys($values), array_keys(self::LIMIT_TYPES));

        if ($unknown !== []) {
            throw new InvalidArgumentException('UNKNOWN_LIMIT: ' . reset($unknown));
        }

        $limits = $this->getLimits();

        foreach ($values as $name => $value) {
            $limits[$name] = $this->validateLimit($name, $value, self::LIMIT_TYPES[$name]);
        }

        if ($limits['issue_window_start'] >= $limits['issue_window_end']) {
            throw new InvalidArgumentException('INVALID_ISSUE_WINDOW');
        }

        foreach ($values as $name => $value) {
            Option::set(self::MODULE_ID, $name, $limits[$name]);
        }

        return $limits;
    }

    public function getVkEmails(): array
    {
        $json = $this->normalizeVkEmails(Option::get(self::MODULE_ID, 'vk_emails', '[]'));

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    public function updateVkEmails(mixed $emails): array
    {
        $normalized = $this->normalizeVkEmails($emails);
        Option::set(self::MODULE_ID, 'vk_emails', $normalized);

        return [
            'emails' => json_decode($normalized, true, 512, JSON_THROW_ON_ERROR),
            'vk_emails' => $normalized,
        ];
    }

    public function sendTestEmail(): array
    {
        $email = trim((string)Option::get(self::MODULE_ID, 'backup_email'));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('BACKUP_EMAIL_NOT_CONFIGURED');
        }

        $result = Event::send([
            'EVENT_NAME' => 'ENPLUS_TEST',
            'LID' => MailSettings::siteId(),
            'LANGUAGE_ID' => MailSettings::languageId(),
            'C_FIELDS' => [
                'EMAIL' => $email,
                'EMAIL_TO' => $email,
                'SUBJECT' => 'Проверка уведомлений enplus.booking',
                'MESSAGE' => 'Тестовое письмо из панели НСИ. Почтовый транспорт Битрикс настроен.',
            ],
        ]);
        if ($result === false || (is_object($result) && method_exists($result, 'isSuccess') && !$result->isSuccess())) {
            throw new RuntimeException('TEST_EMAIL_TRANSPORT_FAILED');
        }

        return [
            'email' => $email,
            'status' => 'queued',
            'message' => 'Тестовое письмо поставлено в очередь на ' . $email,
        ];
    }

    public function normalizeStockRow(array $row): array
    {
        $stockDate = $row['STOCK_DATE'];
        $updatedAt = $row['UPDATED_AT'] ?? null;

        return [
            'id' => (int)$row['ID'],
            'date' => is_object($stockDate) ? $stockDate->format('Y-m-d') : (string)$stockDate,
            'total' => (int)$row['TOTAL'],
            'reserved' => (int)$row['RESERVED'],
            'available' => (int)$row['AVAILABLE'],
            'updated_at' => is_object($updatedAt) ? $updatedAt->format(DATE_ATOM) : $updatedAt,
        ];
    }

    private function getClosedDateRow(string $date): ?array
    {
        return ClosedDateTable::getRow([
            'select' => ['ID', 'CLOSED_DATE', 'SOURCE', 'NOTE'],
            'filter' => ['=CLOSED_DATE' => OrmDate::date($date)],
        ]);
    }

    private function normalizeClosedDateRow(array $row): array
    {
        $closedDate = $row['CLOSED_DATE'];

        return [
            'id' => (int)$row['ID'],
            'date' => is_object($closedDate) ? $closedDate->format('Y-m-d') : (string)$closedDate,
            'source' => (string)($row['SOURCE'] ?? 'manual'),
            'note' => $row['NOTE'] ?? null,
        ];
    }

    private function validateDate(string $date): string
    {
        date_default_timezone_set('Europe/Moscow');

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $errors = DateTimeImmutable::getLastErrors();

        if (
            $parsed === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $parsed->format('Y-m-d') !== $date
        ) {
            throw new InvalidArgumentException('INVALID_DATE');
        }

        return $date;
    }

    private function normalizeVkEmails(mixed $value): string
    {
        if (is_string($value)) {
            $value = trim($value);
            if ($value === '') {
                $value = [];
            } else {
                try {
                    $value = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
                } catch (\JsonException) {
                    throw new InvalidArgumentException('INVALID_VK_EMAILS');
                }
            }
        }
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidArgumentException('INVALID_VK_EMAILS');
        }

        $emails = [];
        foreach ($value as $email) {
            if (!is_string($email)) {
                throw new InvalidArgumentException('INVALID_VK_EMAILS');
            }
            $email = strtolower(trim($email));
            if ($email === '') {
                continue;
            }
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw new InvalidArgumentException('INVALID_VK_EMAILS');
            }
            $emails[$email] = $email;
        }

        return json_encode(
            array_values($emails),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    private function validateLimit(string $name, mixed $value, string $type): int|string
    {
        if ($type === 'json_emails') {
            return $this->normalizeVkEmails($value);
        }

        if ($type === 'email') {
            $email = trim((string)$value);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $error = $name === 'backup_email' ? 'INVALID_BACKUP_EMAIL' : 'INVALID_CONTACT_EMAIL';
                throw new InvalidArgumentException($error);
            }

            return $email;
        }

        if ($type === 'string') {
            return trim((string)$value);
        }

        if ($type === 'time') {
            $value = (string)$value;

            if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value)) {
                throw new InvalidArgumentException('INVALID_LIMIT: ' . $name);
            }

            return $value;
        }

        if (is_int($value)) {
            $normalized = $value;
        } elseif (is_string($value) && preg_match('/^-?\d+$/', $value)) {
            $normalized = (int)$value;
        } else {
            throw new InvalidArgumentException('INVALID_LIMIT: ' . $name);
        }

        $valid = match ($name) {
            'limit_max_cards', 'limit_active_bookings', 'limit_form_timeout' => $normalized > 0,
            'limit_horizon_days', 'archive_days' => $normalized >= 0,
            'limit_deadline_hour', 'return_deadline_hour' => $normalized >= 0 && $normalized <= 23,
            default => false,
        };

        if (!$valid) {
            throw new InvalidArgumentException('INVALID_LIMIT: ' . $name);
        }

        return $normalized;
    }

    private function eventLogService(): EventLogService
    {
        $service = ServiceLocator::getInstance()->get(EventLogService::class);
        if (!$service instanceof EventLogService) {
            throw new RuntimeException('EventLogService is not registered');
        }

        return $service;
    }

    private function assertSuccess(object $result): void
    {
        if (!$result->isSuccess()) {
            throw new RuntimeException(implode('; ', $result->getErrorMessages()));
        }
    }
}
