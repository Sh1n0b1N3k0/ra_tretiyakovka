<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Service\LayoutAssetService;
use Bitrix\Main\DI\ServiceLocator;
use Bitrix\Main\Page\Asset;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;

function runLayoutAssetUnitTests(): int
{
    $tests = [
        'host CSS precedes domain mapping and registration is idempotent without JS chunks' => static function (): void {
            createSqliteConnection();
            $service = ServiceLocator::getInstance()->get(LayoutAssetService::class);
            assertTrue($service instanceof LayoutAssetService);
            $service->register('/local/components/enplus/booking.form/templates/.default/layout.css');
            $service->register('/local/components/enplus/booking.form/templates/.default/layout.css');
            $service->register('/local/components/enplus/booking.my/templates/.default/layout.css');

            assertSame([
                '/local/templates/a-layout/style.css',
                '/local/modules/enplus.booking/assets/domain-status.css',
                '/local/components/enplus/booking.form/templates/.default/layout.css',
                '/local/components/enplus/booking.my/templates/.default/layout.css',
            ], Asset::getInstance()->css);
        },
        'asset service is registered through module autoload and ServiceLocator settings' => static function (): void {
            $root = dirname(__DIR__, 2);
            $settings = require $root . '/local/modules/enplus.booking/.settings.php';
            assertSame(
                LayoutAssetService::class,
                $settings['services']['value'][LayoutAssetService::class]['className']
            );
            $include = file_get_contents($root . '/local/modules/enplus.booking/include.php');
            assertTrue(str_contains($include, "'Beta\\Enplus\\Booking\\Service\\LayoutAssetService'"));
            assertTrue(str_contains($include, 'lib/service/layoutassetservice.php'));
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Layout asset unit: {$name}\n";
    }

    return count($tests);
}
