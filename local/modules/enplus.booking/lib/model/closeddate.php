<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DateField;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\EnumerationField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;

/**
 * Нерабочие (закрытые) даты музея: праздники, санитарные дни, импорт производственного календаря.
 */
class ClosedDateTable extends DataManager
{
    public static function getTableName(): string
    {
        return 'b_enplus_closed_date';
    }

    public static function getMap(): array
    {
        return [
            new IntegerField('ID', ['primary' => true, 'autocomplete' => true]),
            new DateField('CLOSED_DATE', ['required' => true]),
            new EnumerationField('SOURCE', [
                'values' => [
                    ['ID' => 'manual', 'VALUE' => 'Вручную'],
                    ['ID' => 'import', 'VALUE' => 'Импорт'],
                ],
                'default_value' => 'manual',
            ]),
            new StringField('NOTE', ['size' => 255]),
            new DatetimeField('CREATED_AT'),
        ];
    }
}
