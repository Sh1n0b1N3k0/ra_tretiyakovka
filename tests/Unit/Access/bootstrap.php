<?php
declare(strict_types=1);

namespace {
    require_once dirname(__DIR__, 2) . '/bootstrap.php';
}

namespace Bitrix\Main {
    class EventManager
    {
        public static array $handlers = [];
        private static ?self $instance = null;

        public static function getInstance(): self
        {
            return self::$instance ??= new self();
        }

        public function addEventHandler(string $module, string $event, array $callback): void
        {
            self::$handlers[] = [$module, $event, $callback];
        }
    }

    class Loader
    {
        public static array $registrations = [];

        public static function registerAutoLoadClasses(string $moduleId, array $classes): void
        {
            self::$registrations[$moduleId] = $classes;
        }
    }
}

namespace Bitrix\Main\Access {
    class AccessController
    {
        private static ?self $instance = null;

        public static function getInstance(): self
        {
            return self::$instance ??= new self();
        }

        public function check(object $rule, User\AccessibleUser $user): bool
        {
            $rule->user = $user;

            return $rule->execute();
        }
    }
}

namespace {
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
}
