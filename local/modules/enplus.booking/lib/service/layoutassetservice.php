<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Service;

use Bitrix\Main\Page\Asset;
use RuntimeException;

final class LayoutAssetService
{
    public const HOST_CSS = '/local/templates/a-layout/style.css';
    public const DOMAIN_CSS = '/local/modules/enplus.booking/assets/domain-status.css';

    public function register(string $componentCss): void
    {
        if ($componentCss === '') {
            throw new RuntimeException('Component layout CSS is required');
        }

        $asset = Asset::getInstance();
        if (!$asset instanceof Asset) {
            throw new RuntimeException('Asset manager is not available');
        }

        $asset->addCss(self::HOST_CSS, true);
        $asset->addCss(self::DOMAIN_CSS, true);
        $asset->addCss($componentCss, true);
    }
}
