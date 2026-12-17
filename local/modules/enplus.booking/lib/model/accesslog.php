<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;

class AccessLogTable extends DataManager
{
    public static function getTableName(): string
    {
        return 'b_enplus_access_log';
    }

    public static function getMap(): array
    {
        return [
            new IntegerField('ID', ['primary' => true, 'autocomplete' => true]),
            new IntegerField('USER_ID', ['required' => true]),
            new StringField('ENDPOINT', ['required' => true, 'size' => 255]),
            new DatetimeField('LOG_TIME', ['required' => true]),
            new StringField('IP', ['size' => 45]),
            new StringField('USER_AGENT', ['size' => 512]),
        ];
    }
}
