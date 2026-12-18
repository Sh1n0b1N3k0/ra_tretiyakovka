<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\BooleanField;
use Bitrix\Main\ORM\Fields\DateField;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\EnumerationField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\TextField;

class BookingTable extends DataManager
{
    public static function getTableName(): string
    {
        return 'b_enplus_booking';
    }

    public static function getMap(): array
    {
        return [
            new IntegerField('ID', ['primary' => true, 'autocomplete' => true]),
            new IntegerField('USER_ID', ['required' => true]),
            new IntegerField('OWNER_ID', ['required' => true]),
            new DateField('DATE_FROM', ['required' => true]),
            new DateField('DATE_TO', ['required' => true]),
            new DateField('RETURN_DATE', ['required' => true]),
            new IntegerField('CARD_QTY', ['default_value' => 1]),
            new EnumerationField('STATUS', [
                'values' => ['new', 'issued', 'closed', 'cancelled', 'overdue', 'archived'],
                'default_value' => 'new',
            ]),
            new DatetimeField('ISSUED_AT'),
            new DatetimeField('RETURNED_AT'),
            new BooleanField('IS_OVERDUE', ['values' => ['N', 'Y'], 'default_value' => 'N']),
            new DateField('NOTIF_T01_DATE'),
            new DateField('NOTIF_T02_DATE'),
            new DateField('NOTIF_T03_DATE'),
            new DateField('NOTIF_T03_SCHEDULED_DATE'),
            new TextField('RESERVED_DATES'),
            new DatetimeField('CREATED_AT'),
            new DatetimeField('UPDATED_AT'),
        ];
    }
}
