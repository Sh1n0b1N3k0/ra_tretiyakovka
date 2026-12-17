<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DateField;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;

/**
 * Остатки промо-карт по датам.
 *
 * Инвариант: AVAILABLE = TOTAL - RESERVED (пересчёт — BookingService::recalcStock()
 * в той же транзакции, что и изменение брони).
 */
class CardStockTable extends DataManager
{
    public static function getTableName(): string
    {
        return 'b_enplus_card_stock';
    }

    public static function getMap(): array
    {
        return [
            new IntegerField('ID', ['primary' => true, 'autocomplete' => true]),
            new DateField('STOCK_DATE', ['required' => true]),
            new IntegerField('TOTAL', ['default_value' => 0]),
            new IntegerField('RESERVED', ['default_value' => 0]),
            new IntegerField('AVAILABLE', ['default_value' => 0]),
            new DatetimeField('UPDATED_AT'),
        ];
    }
}
