<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Access;

final class ActionDictionary
{
    public const ACTION_AVAILABILITY_VIEW = 'availability_view';
    public const ACTION_BOOKING_CREATE = 'booking_create';
    public const ACTION_BOOKING_VIEW_OWN = 'booking_view_own';
    public const ACTION_BOOKING_CANCEL_OWN = 'booking_cancel_own';
    public const ACTION_BOOKING_UPDATE_OWN = 'booking_update_own';
    public const ACTION_BOOKING_UPDATE = 'booking_update';
    public const ACTION_ADMIN_WORKSPACE = 'admin_workspace';
    public const ACTION_BOOKING_ISSUE = 'booking_issue';
    public const ACTION_BOOKING_UNISSUE = 'booking_unissue';
    public const ACTION_BOOKING_CLOSE = 'booking_close';
    public const ACTION_BOOKING_UNCLOSE = 'booking_unclose';
    public const ACTION_BOOKING_RESTORE = 'booking_restore';
    public const ACTION_BOOKING_CANCEL = 'booking_cancel';
    public const ACTION_BOOKING_CREATE_FOR_OTHER = 'booking_create_for_other';
    public const ACTION_NSI_VIEW = 'nsi_view';
    public const ACTION_NSI_EDIT = 'nsi_edit';
    public const ACTION_EVENTLOG_VIEW = 'eventlog_view';
}
