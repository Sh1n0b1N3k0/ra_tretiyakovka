<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Data\DeleteResult;
use Bitrix\Main\ORM\Data\UpdateResult;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\EnumerationField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;

class EventLogTable extends DataManager
{
    public static function getTableName(): string
    {
        return 'b_enplus_event_log';
    }

    public static function update(mixed $primary, array $fields): UpdateResult
    {
        throw new \Exception('Read-only table');
    }

    public static function delete(mixed $primary): DeleteResult
    {
        throw new \Exception('Read-only table');
    }

    public static function getMap(): array
    {
        return [
            new IntegerField('ID', ['primary' => true, 'autocomplete' => true]),
            new DatetimeField('TIMESTAMP', ['required' => true]),
            new IntegerField('ACTOR_ID', ['required' => true]),
            new EnumerationField('ACTOR_ROLE', [
                'values' => ['R1', 'R2', 'system'],
                'required' => true,
            ]),
            new EnumerationField('ENTITY_TYPE', [
                'values' => ['booking', 'stock'],
                'required' => true,
            ]),
            new IntegerField('ENTITY_ID', ['required' => true]),
            new StringField('OPERATION', ['required' => true, 'size' => 32]),
            new TextField('OLD_DATA'),
            new TextField('NEW_DATA'),
        ];
    }
}
