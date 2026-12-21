<?php
declare(strict_types=1);

namespace Bitrix\Main\ORM\Fields {
    class IntegerField
    {
        public function __construct(string $name, array $parameters = [])
        {
        }
    }

    class StringField extends IntegerField
    {
    }

    class DateField extends IntegerField
    {
    }

    class DatetimeField extends IntegerField
    {
    }

    class EnumField extends IntegerField
    {
    }

    class EnumerationField extends EnumField
    {
    }
}

namespace Bitrix\Main\ORM\Data {
    class Result
    {
        public function __construct(private bool $success = true, private array $errors = [])
        {
        }

        public function isSuccess(): bool
        {
            return $this->success;
        }

        public function getErrorMessages(): array
        {
            return $this->errors;
        }
    }

    class AddResult extends Result
    {
    }

    class UpdateResult extends Result
    {
    }

    class DeleteResult extends Result
    {
    }

    class QueryResult
    {
        public function __construct(private array $rows)
        {
        }

        public function fetchAll(): array
        {
            return $this->rows;
        }
    }

    class DataManager
    {
        private static array $tables = [];
        private static array $sequences = [];

        public static function reset(): void
        {
            self::$tables[static::class] = [];
            self::$sequences[static::class] = 0;
        }

        public static function seed(array $rows): void
        {
            self::$tables[static::class] = [];

            foreach ($rows as $row) {
                self::$tables[static::class][(int)$row['ID']] = $row;
            }

            self::$sequences[static::class] = max(array_column($rows, 'ID') ?: [0]);
        }

        public static function all(): array
        {
            return array_values(self::$tables[static::class] ?? []);
        }

        public static function getRow(array $parameters): ?array
        {
            return self::getList($parameters)->fetchAll()[0] ?? null;
        }

        public static function getList(array $parameters): QueryResult
        {
            $rows = self::all();
            $filter = $parameters['filter'] ?? [];

            $rows = array_values(array_filter($rows, static function (array $row) use ($filter): bool {
                foreach ($filter as $operator => $expected) {
                    $field = preg_replace('/^[^A-Z]+/', '', $operator);
                    $actual = self::normalizeComparable($row[$field]);
                    $expected = self::normalizeComparable($expected);

                    $matches = match (substr($operator, 0, 2)) {
                        '>=' => $actual >= $expected,
                        '<=' => $actual <= $expected,
                        default => $actual === $expected,
                    };

                    if (!$matches) {
                        return false;
                    }
                }

                return true;
            }));

            if (($parameters['order']['STOCK_DATE'] ?? null) === 'ASC') {
                usort($rows, static fn(array $left, array $right): int =>
                    self::normalizeComparable($left['STOCK_DATE'])
                    <=> self::normalizeComparable($right['STOCK_DATE'])
                );
            }

            if (($parameters['order']['CLOSED_DATE'] ?? null) === 'ASC') {
                usort($rows, static fn(array $left, array $right): int =>
                    self::normalizeComparable($left['CLOSED_DATE'])
                    <=> self::normalizeComparable($right['CLOSED_DATE'])
                );
            }

            return new QueryResult($rows);
        }

        public static function add(array $fields): AddResult
        {
            $id = ++self::$sequences[static::class];
            $fields['ID'] ??= $id;
            self::$tables[static::class][$id] = $fields;

            return new AddResult();
        }

        public static function update(int $id, array $fields): UpdateResult
        {
            self::$tables[static::class][$id] = array_merge(
                self::$tables[static::class][$id],
                $fields
            );

            return new UpdateResult();
        }

        public static function delete(int $id): DeleteResult
        {
            unset(self::$tables[static::class][$id]);

            return new DeleteResult();
        }

        private static function normalizeForStorage(array $fields): array
        {
            foreach ($fields as $key => $value) {
                if ($value instanceof \Bitrix\Main\Type\Date) {
                    $fields[$key] = $value instanceof \Bitrix\Main\Type\DateTime
                        ? $value->format('Y-m-d H:i:s')
                        : $value->format('Y-m-d');
                } elseif ($value instanceof \DateTimeInterface) {
                    $fields[$key] = $value->format('Y-m-d H:i:s');
                }
            }

            return $fields;
        }

        private static function normalizeComparable(mixed $value): string
        {
            if ($value instanceof \Bitrix\Main\Type\Date) {
                return $value instanceof \Bitrix\Main\Type\DateTime
                    ? $value->format('Y-m-d H:i:s')
                    : $value->format('Y-m-d');
            }

            return is_object($value) ? $value->format('Y-m-d') : (string)$value;
        }
    }
}

namespace Bitrix\Main\Type {
    class Date extends \DateTime
    {
        public function __construct($time = 'now', $format = null, ?\DateTimeZone $timezone = null)
        {
            if ($format instanceof \DateTimeZone) {
                $timezone = $format;
                $format = null;
            }
            $timezone ??= new \DateTimeZone('Europe/Moscow');
            $string = (string)$time;
            if ($string === '' || $string === 'now') {
                parent::__construct('now', $timezone);

                return;
            }
            if (is_string($format) && $format !== '') {
                $parsed = \DateTimeImmutable::createFromFormat('!' . $format, $string, $timezone);
                if ($parsed !== false) {
                    parent::__construct($parsed->format('Y-m-d H:i:s'), $timezone);

                    return;
                }
            }

            parent::__construct($string, $timezone);
        }

        public function __toString(): string
        {
            return $this->format('Y-m-d');
        }
    }

    class DateTime extends Date
    {
        public function __construct($time = 'now', $format = null, ?\DateTimeZone $timezone = null)
        {
            parent::__construct($time, $format, $timezone);
        }
    }
}

namespace Bitrix\Main\Config {
    class Option
    {
        public static array $values = [];

        public static function get(string $moduleId, string $name, mixed $default = '', mixed $siteId = false): mixed
        {
            return self::$values[$moduleId][$name] ?? $default;
        }

        public static function set(string $moduleId, string $name, mixed $value): void
        {
            self::$values[$moduleId][$name] = $value;
        }

        public static function reset(string $moduleId, array $values): void
        {
            self::$values = [$moduleId => $values];
        }
    }
}

namespace Bitrix\Main\DB {
    class Connection
    {
        public int $started = 0;
        public int $committed = 0;
        public int $rolledBack = 0;

        public function startTransaction(): void
        {
            $this->started++;
        }

        public function commitTransaction(): void
        {
            $this->committed++;
        }

        public function rollbackTransaction(): void
        {
            $this->rolledBack++;
        }

        public function reset(): void
        {
            $this->started = 0;
            $this->committed = 0;
            $this->rolledBack = 0;
        }
    }
}

namespace Bitrix\Main {
    use Bitrix\Main\DB\Connection;

    class Application
    {
        private static ?Connection $connection = null;

        public static function getConnection(): Connection
        {
            return self::$connection ??= new Connection();
        }
    }

    class AccessDeniedException extends \RuntimeException
    {
        public function __construct(string $message = '', int $code = 403, ?\Throwable $previous = null)
        {
            parent::__construct($message ?: 'Access denied.', $code ?: 403, $previous);
        }
    }

    class Event
    {
    }

    class HttpResponse
    {
        public ?int $status = null;

        public function setStatus(int $status): void
        {
            $this->status = $status;
        }
    }

    class Context
    {
        private static ?Context $current = null;
        private HttpResponse $response;

        public function __construct()
        {
            $this->response = new HttpResponse();
        }

        public static function getCurrent(): Context
        {
            return self::$current ??= new Context();
        }

        public function getResponse(): HttpResponse
        {
            return $this->response;
        }

        public function resetResponse(): void
        {
            $this->response = new HttpResponse();
        }
    }
}

namespace Bitrix\Main\DI {
    class ServiceLocator
    {
        private static ?ServiceLocator $instance = null;
        private array $services = [];

        public static function getInstance(): ServiceLocator
        {
            return self::$instance ??= new ServiceLocator();
        }

        public function add(string $id, object $service): void
        {
            $this->services[$id] = $service;
        }

        public function get(string $id): object
        {
            return $this->services[$id] ??= new $id();
        }

        public function reset(): void
        {
            $this->services = [];
        }
    }
}

namespace Bitrix\Main\Engine {
    class CurrentUser
    {
        public function __construct(private int $id)
        {
        }

        public function getId(): int
        {
            return $this->id;
        }
    }

    class Controller
    {
        private CurrentUser $currentUser;

        public function setCurrentUser(CurrentUser $currentUser): void
        {
            $this->currentUser = $currentUser;
        }

        public function getCurrentUser(): CurrentUser
        {
            return $this->currentUser;
        }
    }
}

namespace Bitrix\Main\Engine\ActionFilter {
    abstract class Base
    {
        public function __construct()
        {
        }
    }

    class Authentication
    {
    }

    class Csrf
    {
    }

    class HttpMethod
    {
        public function __construct(public array $methods)
        {
        }
    }
}

namespace Bitrix\Main\Access {
    interface AccessibleItem
    {
    }

    abstract class BaseAccessController
    {
        public static function can(int $userId, string $action, ?int $itemId = null, mixed $params = null): bool
        {
            $controller = new static();
            $user = $controller->loadUser($userId);
            $controller->loadItem($itemId);
            $ruleName = str_replace(' ', '', ucwords(str_replace('_', ' ', $action))) . 'Rule';
            $namespace = (new \ReflectionClass($controller))->getNamespaceName();
            $ruleClass = $namespace . '\\Rule\\' . $ruleName;
            $rule = new $ruleClass();
            $rule->user = $user;

            return $rule->execute(null, $params);
        }

        abstract protected function loadItem(?int $itemId = null): ?AccessibleItem;

        abstract protected function loadUser(int $userId): User\AccessibleUser;
    }
}

namespace Bitrix\Main\Access\User {
    interface AccessibleUser
    {
        public function isAdmin(): bool;

        public function getUserId(): int;

        public function getAccessCodes(): array;
    }

    abstract class UserModel implements AccessibleUser
    {
        public static array $administrators = [];
        public static array $accessCodes = [];

        protected function __construct(protected int $userId)
        {
        }

        public static function createFromId(int $userId): static
        {
            return new static($userId);
        }

        public function getId(): int
        {
            return $this->userId;
        }

        public function getUserId(): int
        {
            return $this->userId;
        }

        public function getAccessCodes(): array
        {
            return self::$accessCodes[$this->userId] ?? [];
        }

        public function isAdmin(): bool
        {
            return self::$administrators[$this->userId] ?? false;
        }
    }
}

namespace Bitrix\Main\Access\Model {
    class UserModel extends \Bitrix\Main\Access\User\UserModel
    {
    }
}

namespace Bitrix\Main\Access\Rule {
    abstract class AbstractRule
    {
        public mixed $user;

        abstract public function execute(
            ?\Bitrix\Main\Access\AccessibleItem $item = null,
            mixed $params = null
        ): bool;
    }
}

namespace Bitrix\Main\Routing {
    class RoutingConfigurator
    {
        public array $routes = [];
        public array $namedRoutes = [];
        private string $prefix = '';

        public function prefix(string $prefix): RoutingConfigurator
        {
            $this->prefix = trim($prefix, '/');

            return $this;
        }

        public function group(callable $group): void
        {
            $group($this);
        }

        public function get(string $uri, mixed $controller): Route
        {
            return $this->addRoute('GET', $uri, $controller);
        }

        public function put(string $uri, mixed $controller): Route
        {
            return $this->addRoute('PUT', $uri, $controller);
        }

        public function post(string $uri, mixed $controller): Route
        {
            return $this->addRoute('POST', $uri, $controller);
        }

        private function addRoute(string $method, string $uri, mixed $controller): Route
        {
            $route = new Route($this, $method, '/' . $this->prefix . '/' . ltrim($uri, '/'), $controller);
            $this->routes[] = $route;

            return $route;
        }
    }

    class Route
    {
        public array $conditions = [];
        public ?string $name = null;

        public function __construct(
            private RoutingConfigurator $configurator,
            public string $method,
            public string $uri,
            public mixed $controller
        ) {
        }

        public function controllerTarget(): array
        {
            if ($this->controller instanceof \Closure) {
                $vars = (new \ReflectionFunction($this->controller))->getStaticVariables();

                return [$vars['controllerClass'], $vars['actionName']];
            }

            return [$this->controller[0], $this->controller[1]];
        }

        public function where(string $parameter, string $pattern): Route
        {
            $this->conditions[$parameter] = $pattern;

            return $this;
        }

        public function name(string $name): Route
        {
            $this->name = $name;
            $this->configurator->namedRoutes[$name] = $this;

            return $this;
        }
    }
}

namespace Bitrix\Main\Mail {
    class Event
    {
        public static array $events = [];
        public static mixed $result = null;
        public static ?\Throwable $exception = null;

        public static function send(array $fields): mixed
        {
            if (self::$exception !== null) {
                throw self::$exception;
            }
            self::$events[] = $fields;

            return self::$result ?? new class {
                public function isSuccess(): bool
                {
                    return true;
                }
            };
        }

        public static function reset(): void
        {
            self::$events = [];
            self::$result = null;
            self::$exception = null;
        }
    }
}

namespace Beta\Enplus\Booking\Service {
    class NotificationService
    {
        public static array $calls = [];

        public function __construct()
        {
            self::$calls[] = 'construct';
        }
    }
}

namespace Beta\Enplus\Booking\Model {
    class EventLogTable extends \Bitrix\Main\ORM\Data\DataManager
    {
    }
}

namespace Bitrix\Main\Page {
    class Asset
    {
        private static ?self $instance = null;
        public array $css = [];

        public static function getInstance(): self
        {
            return self::$instance ??= new self();
        }

        public function addCss(string $path, bool $unique = false): void
        {
            if (!$unique || !in_array($path, $this->css, true)) {
                $this->css[] = $path;
            }
        }
    }
}

namespace {
    $root = dirname(__DIR__, 3);

    require $root . '/local/modules/enplus.booking/lib/model/cardstock.php';
    require $root . '/local/modules/enplus.booking/lib/model/closeddate.php';
    require $root . '/local/modules/enplus.booking/lib/model/accesslog.php';
    require $root . '/local/modules/enplus.booking/lib/service/eventlogservice.php';
    require $root . '/local/modules/enplus.booking/lib/mail/mailsettings.php';
    require $root . '/local/modules/enplus.booking/lib/service/nsiservice.php';
    require $root . '/local/modules/enplus.booking/lib/service/layoutassetservice.php';
    require $root . '/local/modules/enplus.booking/lib/service/ormdate.php';
    require $root . '/local/modules/enplus.booking/lib/access/model/usermodel.php';
    require $root . '/local/modules/enplus.booking/lib/import/calendarparserinterface.php';
    require $root . '/local/modules/enplus.booking/lib/import/unsupportedcalendarformatexception.php';
    require $root . '/local/modules/enplus.booking/lib/import/abstractcalendarparser.php';
    require $root . '/local/modules/enplus.booking/lib/import/xmlcalendarparser.php';
    require $root . '/local/modules/enplus.booking/lib/import/jsoncalendarparser.php';
    require $root . '/local/modules/enplus.booking/lib/import/icalparser.php';
    require $root . '/local/modules/enplus.booking/lib/service/calendarimportservice.php';
    require $root . '/local/modules/enplus.booking/lib/service/availabilityservice.php';
    require $root . '/local/modules/enplus.booking/lib/access/actiondictionary.php';
    require $root . '/local/modules/enplus.booking/lib/access/accesspolicyinterface.php';
    require $root . '/local/modules/enplus.booking/lib/access/bookingaccesspolicy.php';
    require $root . '/local/modules/enplus.booking/lib/access/rule/bookingaccessrule.php';
    require $root . '/local/modules/enplus.booking/lib/access/bookingaccesscontroller.php';
    require $root . '/local/modules/enplus.booking/lib/access/nsiaccesscontroller.php';
    require $root . '/local/modules/enplus.booking/lib/access/rule/nsieditrule.php';
    require $root . '/local/modules/enplus.booking/lib/access/rule/nsiviewrule.php';
    require $root . '/local/modules/enplus.booking/lib/controller/base.php';
    require $root . '/local/modules/enplus.booking/lib/controller/filter/access.php';
    require $root . '/local/modules/enplus.booking/lib/controller/nsi.php';
    require $root . '/local/modules/enplus.booking/lib/controller/availability.php';
    require $root . '/local/modules/enplus.booking/lib/controller/booking.php';
    require $root . '/local/modules/enplus.booking/lib/controller/admin.php';
    require $root . '/local/modules/enplus.booking/lib/controller/eventlog.php';
    require $root . '/local/modules/enplus.booking/lib/controller/user.php';
}
