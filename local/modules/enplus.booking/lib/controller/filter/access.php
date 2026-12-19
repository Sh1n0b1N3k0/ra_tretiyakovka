<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Controller\Filter;

use Beta\Enplus\Booking\Controller\BaseController;
use Bitrix\Main\Engine\ActionFilter\Base;
use Bitrix\Main\Event;

final class Access extends Base
{
    public function __construct(private BaseController $baseController, private string $actionName)
    {
        parent::__construct();
    }

    public function onBeforeAction(Event $event): void
    {
        $this->baseController->authorizeAction($this->actionName);
    }
}
