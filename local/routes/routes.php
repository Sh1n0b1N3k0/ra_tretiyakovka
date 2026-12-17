<?php
declare(strict_types=1);

use Bitrix\Main\Routing\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    include_once __DIR__ . '/../modules/enplus.booking/routes.php';
};
