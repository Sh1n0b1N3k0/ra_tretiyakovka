<?php
declare(strict_types=1);

namespace {
    require_once __DIR__ . '/../Nsi/bootstrap.php';
}

namespace Bitrix\Main {
    class Loader
    {
        public static function includeModule(string $moduleId): bool
        {
            return $moduleId === 'enplus.booking';
        }
    }
}

namespace Bitrix\Main\UI {
    class Extension
    {
        public static array $loaded = [];

        public static function load(array $extensions): void
        {
            self::$loaded = array_merge(self::$loaded, $extensions);
        }
    }
}

namespace Bitrix\Main\Web {
    class Json
    {
        public static function encode(mixed $value, int $flags = 0): string
        {
            return json_encode($value, $flags | JSON_THROW_ON_ERROR);
        }
    }
}

namespace {
    class CBitrixComponent
    {
        public array $arResult = [];
        public bool $templateIncluded = false;

        public function includeComponentTemplate(): void
        {
            $this->templateIncluded = true;
        }
    }

    class CUser
    {
        public function __construct(private int $id)
        {
        }

        public function GetID(): int
        {
            return $this->id;
        }
    }

    function htmlspecialcharsbx(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    $root = dirname(__DIR__, 3);
    require_once $root . '/local/modules/enplus.booking/lib/access/rule/nsiviewrule.php';
    require_once $root . '/local/components/enplus/nsi.panel/class.php';
}
