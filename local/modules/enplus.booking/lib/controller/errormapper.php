<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Controller;

use Beta\Enplus\Booking\Exception\BookingValidationException;
use Beta\Enplus\Booking\Exception\InsufficientCardsException;
use Beta\Enplus\Booking\Import\UnsupportedCalendarFormatException;
use Bitrix\Main\AccessDeniedException;
use Throwable;

/**
 * Преобразует исключения модуля в элементы `errors[]` ответа контроллера.
 *
 * Контракт ответа (docs/specs/api.md, §1.4): у каждой ошибки строковый машинный `code`,
 * человекочитаемый `message` и, при наличии, `customData` с деталями. Ошибки валидации
 * брони возвращаются все сразу, по одному элементу на причину.
 */
final class ErrorMapper
{
    /** Ключи ошибки валидации, которые не переносятся в customData. */
    private const RESERVED_KEYS = ['code', 'message'];

    /**
     * @return list<array{code: string, message: string, customData: array<string, mixed>}>|null
     *         null — исключение не относится к контракту модуля и обрабатывается штатно ядром.
     */
    public static function map(Throwable $exception): ?array
    {
        if ($exception instanceof BookingValidationException) {
            $errors = [];
            foreach ($exception->getValidationResult()->errors as $error) {
                $code = (string)($error['code'] ?? 'VALIDATION_FAILED');
                $errors[] = self::error(
                    $code,
                    (string)($error['message'] ?? $code),
                    array_diff_key($error, array_flip(self::RESERVED_KEYS))
                );
            }

            return $errors !== [] ? $errors : [self::error('VALIDATION_FAILED', 'VALIDATION_FAILED')];
        }

        if ($exception instanceof InsufficientCardsException) {
            return [self::error(
                'INSUFFICIENT_CARDS',
                $exception->getMessage(),
                [
                    'date' => $exception->stockDate,
                    'available' => $exception->available,
                    'requested' => $exception->requested,
                ]
            )];
        }

        if ($exception instanceof AccessDeniedException) {
            return [self::error('ACCESS_DENIED', 'Access denied')];
        }

        if ($exception instanceof UnsupportedCalendarFormatException) {
            return [self::error('UNSUPPORTED_CALENDAR_FORMAT', $exception->getMessage())];
        }

        // Остальные исключения модуля несут код в начале сообщения: `WRONG_STATUS`,
        // `BOOKING_NOT_FOUND: 15`, `INVALID_DATE`. Текст после двоеточия — детали.
        $message = $exception->getMessage();
        if (preg_match('/^([A-Z][A-Z0-9]*(?:_[A-Z0-9]+)+)(?::\s*(.*))?$/s', $message, $matches) === 1) {
            $customData = isset($matches[2]) && $matches[2] !== '' ? ['detail' => $matches[2]] : [];

            return [self::error($matches[1], $message, $customData)];
        }

        return null;
    }

    /**
     * @return array{code: string, message: string, customData: array<string, mixed>}
     */
    private static function error(string $code, string $message, array $customData = []): array
    {
        return ['code' => $code, 'message' => $message, 'customData' => $customData];
    }
}
