<?php
declare(strict_types=1);

namespace Bitrix\Main\DB {
    class Connection
    {
        public function __construct(private \PDO $pdo)
        {
        }

        public function getPdo(): \PDO
        {
            return $this->pdo;
        }

        public function startTransaction(): void
        {
            $this->pdo->beginTransaction();
        }

        public function commitTransaction(): void
        {
            $this->pdo->commit();
        }

        public function rollbackTransaction(): void
        {
            $this->pdo->rollBack();
        }

        public function query(string $sql, array $parameters = []): QueryResult
        {
            if ($this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $sql = preg_replace('/\s+FOR UPDATE\b/', '', $sql) ?? $sql;
            }

            $statement = $this->pdo->prepare($sql);
            $statement->execute($parameters);

            return new QueryResult($statement);
        }

        public function getSqlHelper(): SqlHelper
        {
            return new SqlHelper();
        }
    }

    class SqlHelper
    {
        public function convertToDbDate(mixed $value): string
        {
            $date = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : (string)$value;

            return "'" . $date . "'";
        }
    }

    class QueryResult
    {
        public function __construct(private \PDOStatement $statement)
        {
        }

        public function fetch(): array|false
        {
            return $this->statement->fetch(\PDO::FETCH_ASSOC);
        }

        public function fetchAll(): array
        {
            return $this->statement->fetchAll(\PDO::FETCH_ASSOC);
        }
    }
}

namespace Bitrix\Main {
    use Bitrix\Main\DB\Connection;

    class Application
    {
        private static Connection $connection;

        public static function setConnection(Connection $connection): void
        {
            self::$connection = $connection;
        }

        public static function getConnection(): Connection
        {
            return self::$connection;
        }
    }

    class SystemException extends \RuntimeException
    {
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
        private static ?self $current = null;
        private HttpResponse $response;

        public function __construct()
        {
            $this->response = new HttpResponse();
        }

        public static function getCurrent(): self
        {
            return self::$current ??= new self();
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

namespace Bitrix\Main\Config {
    class Option
    {
        private static array $values = [];

        public static function get(string $moduleId, string $name, mixed $default = ''): mixed
        {
            return self::$values[$moduleId][$name] ?? $default;
        }

        public static function set(string $moduleId, string $name, mixed $value): void
        {
            self::$values[$moduleId][$name] = $value;
        }

        public static function reset(string $moduleId, array $values): void
        {
            self::$values[$moduleId] = $values;
        }
    }
}

namespace Bitrix\Main\DI {
    class ServiceLocator
    {
        private static ?self $instance = null;
        private array $services = [];

        public static function getInstance(): self
        {
            return self::$instance ??= new self();
        }

        public function get(string $class): object
        {
            return $this->services[$class] ??= new $class();
        }

        public function reset(): void
        {
            $this->services = [];
        }

        public function set(string $class, object $service): void
        {
            $this->services[$class] = $service;
        }
    }
}

namespace Bitrix\Main\Diag {
    class Debug
    {
        public static array $records = [];

        public static function log(mixed $message, ?string $channel = null): void
        {
            self::$records[] = ['message' => $message, 'channel' => $channel];
        }

        public static function writeToFile(mixed $var, string $varName = '', string $fileName = ''): void
        {
            self::$records[] = ['message' => $var, 'channel' => $varName];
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

namespace Bitrix\Main\ORM\Fields {
    abstract class BaseField
    {
        public function __construct(protected string $name, protected array $parameters = [])
        {
        }
    }

    class IntegerField extends BaseField
    {
    }

    class StringField extends BaseField
    {
    }

    class TextField extends BaseField
    {
    }

    class DateField extends BaseField
    {
    }

    class DatetimeField extends BaseField
    {
    }

    class EnumField extends BaseField
    {
    }

    class EnumerationField extends EnumField
    {
    }

    class BooleanField extends BaseField
    {
    }
}

namespace Bitrix\Main\ORM\Data {
    use Bitrix\Main\Application;
    use Bitrix\Main\DB\QueryResult;

    abstract class DataManager
    {
        abstract public static function getTableName(): string;

        public static function add(array $fields): AddResult
        {
            $columns = array_keys($fields);
            $quotedColumns = array_map(fn(string $column): string => "`{$column}`", $columns);
            $placeholders = array_fill(0, count($columns), '?');
            $sql = sprintf(
                'INSERT INTO %s (%s) VALUES (%s)',
                static::getTableName(),
                implode(', ', $quotedColumns),
                implode(', ', $placeholders)
            );
            Application::getConnection()->query($sql, self::normalizeValues(array_values($fields)));
            $id = (int)Application::getConnection()->getPdo()->lastInsertId();

            return new AddResult($id);
        }

        public static function update(mixed $primary, array $fields): UpdateResult
        {
            $assignments = [];
            foreach (array_keys($fields) as $column) {
                $assignments[] = "`{$column}` = ?";
            }
            $parameters = self::normalizeValues(array_values($fields));
            $parameters[] = $primary;
            $sql = sprintf(
                'UPDATE %s SET %s WHERE ID = ?',
                static::getTableName(),
                implode(', ', $assignments)
            );
            Application::getConnection()->query($sql, $parameters);

            return new UpdateResult();
        }

        public static function getById(mixed $primary): QueryResult
        {
            return Application::getConnection()->query(
                sprintf('SELECT * FROM %s WHERE ID = ?', static::getTableName()),
                [$primary]
            );
        }

        public static function getRow(array $parameters): ?array
        {
            $row = static::getList($parameters)->fetch();

            return is_array($row) ? $row : null;
        }

        public static function delete(mixed $primary): DeleteResult
        {
            Application::getConnection()->query(
                sprintf('DELETE FROM %s WHERE ID = ?', static::getTableName()),
                [$primary]
            );

            return new DeleteResult();
        }

        public static function getCount(array $filter = []): int
        {
            $where = [];
            $values = [];
            foreach ($filter as $expression => $value) {
                if (is_array($value)) {
                    $column = ltrim($expression, '=!');
                    $placeholders = implode(', ', array_fill(0, count($value), '?'));
                    $operator = str_starts_with($expression, '!') ? 'NOT IN' : 'IN';
                    $where[] = "`{$column}` {$operator} ({$placeholders})";
                    $values = array_merge($values, array_values($value));
                    continue;
                }

                $operator = substr($expression, 0, 2);
                if (in_array($operator, ['>=', '<=', '!='], true)) {
                    $column = substr($expression, 2);
                } elseif (str_starts_with($expression, '<') || str_starts_with($expression, '>')) {
                    $operator = substr($expression, 0, 1);
                    $column = substr($expression, 1);
                } else {
                    $operator = '=';
                    $column = ltrim($expression, '=');
                }
                $where[] = "`{$column}` {$operator} ?";
                $values[] = $value;
            }
            $sql = 'SELECT COUNT(*) FROM ' . static::getTableName();
            if ($where !== []) {
                $sql .= ' WHERE ' . implode(' AND ', $where);
            }

            return (int)Application::getConnection()->query($sql, self::normalizeValues($values))
                ->fetch()['COUNT(*)'];
        }

        public static function getList(array $parameters): QueryResult
        {
            $select = $parameters['select'] ?? [];
            $columns = $select === []
                ? '*'
                : implode(', ', array_map(fn(string $column): string => "`{$column}`", $select));
            $where = [];
            $values = [];
            foreach ($parameters['filter'] ?? [] as $expression => $value) {
                if (is_array($value)) {
                    $column = ltrim($expression, '=');
                    $placeholders = implode(', ', array_fill(0, count($value), '?'));
                    $where[] = "`{$column}` IN ({$placeholders})";
                    $values = array_merge($values, array_values($value));
                    continue;
                }

                $operator = substr($expression, 0, 2);
                if (in_array($operator, ['>=', '<=', '!='], true)) {
                    $column = substr($expression, 2);
                } elseif (str_starts_with($expression, '<') || str_starts_with($expression, '>')) {
                    $operator = substr($expression, 0, 1);
                    $column = substr($expression, 1);
                } else {
                    $operator = '=';
                    $column = ltrim($expression, '=');
                }
                $where[] = "`{$column}` {$operator} ?";
                $values[] = $value;
            }

            $sql = sprintf('SELECT %s FROM %s', $columns, static::getTableName());
            if ($where !== []) {
                $sql .= ' WHERE ' . implode(' AND ', $where);
            }
            $orderBy = [];
            foreach ($parameters['order'] ?? [] as $column => $direction) {
                $orderBy[] = "`{$column}` " . ($direction === 'DESC' ? 'DESC' : 'ASC');
            }
            if ($orderBy !== []) {
                $sql .= ' ORDER BY ' . implode(', ', $orderBy);
            }
            if (isset($parameters['limit'])) {
                $sql .= ' LIMIT ' . (int)$parameters['limit'];
            }
            if (isset($parameters['offset'])) {
                $sql .= ' OFFSET ' . (int)$parameters['offset'];
            }

            return Application::getConnection()->query($sql, self::normalizeValues($values));
        }

        private static function normalizeValues(array $values): array
        {
            return array_map(
                static function (mixed $value): mixed {
                    if ($value instanceof \Bitrix\Main\Type\Date) {
                        return $value instanceof \Bitrix\Main\Type\DateTime
                            ? $value->format('Y-m-d H:i:s')
                            : $value->format('Y-m-d');
                    }

                    return $value instanceof \DateTimeInterface
                        ? $value->format('Y-m-d H:i:s')
                        : $value;
                },
                $values
            );
        }
    }

    class AddResult
    {
        public function __construct(private int $id)
        {
        }

        public function isSuccess(): bool
        {
            return true;
        }

        public function getId(): int
        {
            return $this->id;
        }

        public function getErrorMessages(): array
        {
            return [];
        }
    }

    class UpdateResult
    {
        public function isSuccess(): bool
        {
            return true;
        }

        public function getErrorMessages(): array
        {
            return [];
        }
    }

    class DeleteResult
    {
        public function isSuccess(): bool
        {
            return true;
        }

        public function getErrorMessages(): array
        {
            return [];
        }
    }
}

namespace Bitrix\Main {
    class UserTable extends ORM\Data\DataManager
    {
        public static function getTableName(): string
        {
            return 'b_enplus_test_user';
        }
    }
}

namespace Bitrix\Main\Mail {
    class Event
    {
        public static array $sent = [];
        public static array $failFor = [];
        public static int $delayMicroseconds = 0;

        public static function send(array $fields): void
        {
            $bookingId = (int)($fields['C_FIELDS']['BOOKING_ID'] ?? 0);
            $eventName = (string)$fields['EVENT_NAME'];
            $email = (string)($fields['C_FIELDS']['EMAIL'] ?? '');

            if (in_array($bookingId . ':' . $eventName . ':' . $email, self::$failFor, true)
                || in_array($bookingId . ':' . $eventName, self::$failFor, true)
            ) {
                throw new \RuntimeException('Mail transport failed for booking ' . $bookingId);
            }
            if (self::$delayMicroseconds > 0) {
                usleep(self::$delayMicroseconds);
            }

            self::$sent[] = $fields;
        }

        public static function reset(): void
        {
            self::$sent = [];
            self::$failFor = [];
            self::$delayMicroseconds = 0;
        }
    }
}

namespace Bitrix\Main\Localization {
    class Loc
    {
        public static function loadMessages(string $file): void
        {
        }
    }
}

namespace Bitrix\Main {
    class ModuleManager
    {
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
        /** @var list<\Bitrix\Main\Error> */
        private array $errors = [];

        public function setCurrentUser(CurrentUser $user): void
        {
            $this->currentUser = $user;
        }

        public function getCurrentUser(): CurrentUser
        {
            return $this->currentUser;
        }

        /** Как в ядре: ошибка из исключения с числовым кодом исключения. */
        protected function runProcessingException(\Exception $e)
        {
            $this->errors[] = new \Bitrix\Main\Error($e->getMessage(), $e->getCode());
        }

        protected function addError(\Bitrix\Main\Error $error)
        {
            $this->errors[] = $error;

            return $this;
        }

        /** @return list<\Bitrix\Main\Error> */
        public function getErrors(): array
        {
            return $this->errors;
        }

        /** Тестовый аналог перехвата исключения ядром в Controller::run(). */
        public function processExceptionForTest(\Throwable $e): void
        {
            $this->runProcessingException($e);
        }
    }
}

namespace Bitrix\Main {
    class Error
    {
        public function __construct(
            private string $message,
            private int|string $code = 0,
            private mixed $customData = null
        ) {
        }

        public function getMessage(): string
        {
            return $this->message;
        }

        public function getCode(): int|string
        {
            return $this->code;
        }

        public function getCustomData(): mixed
        {
            return $this->customData;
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
            $controller->loadItem($itemId);
            $ruleName = str_replace(' ', '', ucwords(str_replace('_', ' ', $action))) . 'Rule';
            $ruleClass = (new \ReflectionClass($controller))->getNamespaceName() . '\\Rule\\' . $ruleName;
            $rule = new $ruleClass();
            $rule->user = $controller->loadUser($userId);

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

        public function prefix(string $prefix): self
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

        public function where(string $parameter, string $pattern): self
        {
            $this->conditions[$parameter] = $pattern;

            return $this;
        }

        public function name(string $name): self
        {
            $this->name = $name;
            $this->configurator->namedRoutes[$name] = $this;

            return $this;
        }
    }
}

namespace {
    if (!defined('SITE_ID')) {
        define('SITE_ID', 's1');
    }

    class CModule
    {
    }

    class CAgent
    {
        public static array $agents = [];

        public static function AddAgent(
            string $name,
            string $module,
            string $periodic,
            int $interval,
            string $dateCheck = '',
            string $active = 'Y',
            string $nextExec = ''
        ): int|false {
            self::$agents[$name] = [
                'name' => $name,
                'module' => $module,
                'periodic' => $periodic,
                'interval' => $interval,
                'active' => $active,
                'next_exec' => $nextExec,
            ];

            return count(self::$agents);
        }

        public static function RemoveAgent(string $name, string $module): void
        {
            if ((self::$agents[$name]['module'] ?? null) === $module) {
                unset(self::$agents[$name]);
            }
        }

        public static function reset(): void
        {
            self::$agents = [];
        }
    }

    class MailEventResultDouble
    {
        public function __construct(private array $rows)
        {
        }

        public function Fetch(): array|false
        {
            return array_shift($this->rows) ?? false;
        }
    }

    class CEventType
    {
        public static array $types = [];

        public function GetList(array $filter = []): MailEventResultDouble
        {
            $rows = array_values(array_filter(self::$types, static function (array $type) use ($filter): bool {
                foreach ($filter as $field => $value) {
                    if (($type[$field] ?? null) !== $value) {
                        return false;
                    }
                }

                return true;
            }));

            return new MailEventResultDouble($rows);
        }

        public function Add(array $fields): int
        {
            $fields['ID'] = count(self::$types) + 1;
            self::$types[] = $fields;

            return $fields['ID'];
        }

        public static function reset(): void
        {
            self::$types = [];
        }
    }

    class CEventMessage
    {
        public static array $templates = [];

        public function GetList(string $by, string $order, array $filter = []): MailEventResultDouble
        {
            $rows = array_values(array_filter(self::$templates, static function (array $template) use ($filter): bool {
                foreach ($filter as $field => $value) {
                    if ($field === 'SITE_ID') {
                        if (!in_array($value, $template['LID'] ?? [], true)) {
                            return false;
                        }
                    } elseif (($template[$field] ?? null) !== $value) {
                        return false;
                    }
                }

                return true;
            }));

            return new MailEventResultDouble($rows);
        }

        public function Add(array $fields): int
        {
            $fields['ID'] = count(self::$templates) + 1;
            self::$templates[] = $fields;

            return $fields['ID'];
        }

        public function Update(int $id, array $fields): bool
        {
            foreach (self::$templates as $index => $template) {
                if ((int)$template['ID'] === $id) {
                    self::$templates[$index] = array_merge($template, $fields, ['ID' => $id]);

                    return true;
                }
            }

            return false;
        }

        public static function reset(): void
        {
            self::$templates = [];
        }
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

        public static function reset(): void
        {
            self::$instance = null;
        }
    }
}

namespace Enplus\Tests {
    use Bitrix\Main\Application;
    use Bitrix\Main\Config\Option;
    use Bitrix\Main\Context;
    use Bitrix\Main\DB\Connection;
    use Bitrix\Main\DI\ServiceLocator;
    use Bitrix\Main\Diag\Debug;

    spl_autoload_register(static function (string $class): void {
        $prefix = 'Beta\\Enplus\\Booking\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }

        $relative = substr($class, strlen($prefix));
        $parts = explode('\\', $relative);
        $className = array_pop($parts);
        if (str_ends_with($className, 'Table')) {
            $className = substr($className, 0, -5);
        }
        if ($parts === ['Controller'] && str_ends_with($className, 'Controller')) {
            $className = substr($className, 0, -10);
        }
        $parts[] = $className;
        $path = dirname(__DIR__) . '/local/modules/enplus.booking/lib/'
            . str_replace('\\', '/', strtolower(implode('\\', $parts))) . '.php';
        if (is_file($path)) {
            require_once $path;
        }
    });

    function useConnection(\PDO $pdo): void
    {
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);
        Application::setConnection(new Connection($pdo));
        ServiceLocator::getInstance()->reset();
        \CAgent::reset();
        \CEventType::reset();
        \CEventMessage::reset();
        \Bitrix\Main\Mail\Event::reset();
        Debug::$records = [];
        Context::getCurrent()->resetResponse();
        \Bitrix\Main\Page\Asset::reset();
        Option::reset('enplus.booking', [
            'limit_max_cards' => 6,
            'limit_horizon_days' => 7,
            'limit_deadline_hour' => 16,
            'limit_form_timeout' => 1800,
            'issue_window_start' => '14:00',
            'issue_window_end' => '18:00',
            'return_deadline_hour' => 12,
            'contact_name' => '',
            'contact_email' => '',
            'backup_email' => '',
            'issue_location' => '',
            'return_location' => '',
            'use_cagent_scheduler' => 'Y',
            'mail_cron_max_batches' => 40,
            'mail_site_id' => 's1',
            'mail_language_id' => 'ru',
            'vk_emails' => '[]',
            'archive_days' => 7,
        ]);
    }

    function createSqliteConnection(): \PDO
    {
        $pdo = new \PDO('sqlite::memory:');
        useConnection($pdo);
        $pdo->exec('CREATE TABLE b_enplus_booking (
            ID INTEGER PRIMARY KEY AUTOINCREMENT,
            USER_ID INTEGER NOT NULL,
            OWNER_ID INTEGER NOT NULL,
            DATE_FROM TEXT NOT NULL,
            DATE_TO TEXT NOT NULL,
            RETURN_DATE TEXT NOT NULL,
            CARD_QTY INTEGER NOT NULL,
            STATUS TEXT NOT NULL,
            ISSUED_AT TEXT NULL,
            RETURNED_AT TEXT NULL,
            CREATED_AT TEXT NULL,
            UPDATED_AT TEXT NULL,
            IS_OVERDUE TEXT NOT NULL DEFAULT \'N\',
            NOTIF_T01_DATE TEXT NULL,
            NOTIF_T02_DATE TEXT NULL,
            NOTIF_T03_DATE TEXT NULL,
            NOTIF_T03_SCHEDULED_DATE TEXT NULL,
            RESERVED_DATES TEXT NOT NULL
        )');
        $pdo->exec('CREATE TABLE b_enplus_card_stock (
            ID INTEGER PRIMARY KEY AUTOINCREMENT,
            STOCK_DATE TEXT NOT NULL UNIQUE,
            TOTAL INTEGER NOT NULL,
            RESERVED INTEGER NOT NULL,
            AVAILABLE INTEGER NOT NULL,
            UPDATED_AT TEXT NULL
        )');
        $pdo->exec('CREATE TABLE b_enplus_closed_date (
            ID INTEGER PRIMARY KEY AUTOINCREMENT,
            CLOSED_DATE TEXT NOT NULL UNIQUE,
            SOURCE TEXT NOT NULL DEFAULT \'manual\',
            NOTE TEXT NULL,
            CREATED_AT TEXT NULL
        )');
        $pdo->exec('CREATE TABLE b_enplus_access_log (
            ID INTEGER PRIMARY KEY AUTOINCREMENT,
            USER_ID INTEGER NOT NULL,
            ENDPOINT TEXT NOT NULL,
            LOG_TIME TEXT NOT NULL,
            IP TEXT NULL,
            USER_AGENT TEXT NULL
        )');
        $pdo->exec('CREATE TABLE b_enplus_event_log (
            ID INTEGER PRIMARY KEY AUTOINCREMENT,
            TIMESTAMP TEXT NOT NULL,
            ACTOR_ID INTEGER NOT NULL,
            ACTOR_ROLE TEXT NOT NULL,
            ENTITY_TYPE TEXT NOT NULL,
            ENTITY_ID INTEGER NOT NULL,
            OPERATION TEXT NOT NULL,
            OLD_DATA TEXT NULL,
            NEW_DATA TEXT NULL
        )');
        $pdo->exec('CREATE TABLE b_enplus_test_user (
            ID INTEGER PRIMARY KEY AUTOINCREMENT,
            EMAIL TEXT NULL,
            NAME TEXT NULL,
            SECOND_NAME TEXT NULL,
            LAST_NAME TEXT NULL,
            LOGIN TEXT NULL,
            ACTIVE TEXT NOT NULL DEFAULT \'Y\',
            WORK_COMPANY TEXT NULL,
            WORK_POSITION TEXT NULL
        )');

        return $pdo;
    }

    function insertStock(\PDO $pdo, string $date, int $total, int $reserved, int $available): void
    {
        $statement = $pdo->prepare(
            'INSERT INTO b_enplus_card_stock (STOCK_DATE, TOTAL, RESERVED, AVAILABLE) VALUES (?, ?, ?, ?)'
        );
        $statement->execute([$date, $total, $reserved, $available]);
    }

    function insertClosedDate(\PDO $pdo, string $date): void
    {
        $statement = $pdo->prepare(
            'INSERT INTO b_enplus_closed_date (CLOSED_DATE, SOURCE) VALUES (?, \'manual\')'
        );
        $statement->execute([$date]);
    }

    function fetchStock(\PDO $pdo, string $date): array
    {
        $statement = $pdo->prepare('SELECT * FROM b_enplus_card_stock WHERE STOCK_DATE = ?');
        $statement->execute([$date]);
        $row = $statement->fetch(\PDO::FETCH_ASSOC);
        assertTrue(is_array($row), "Stock row not found: {$date}");

        return $row;
    }

    function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            throw new \RuntimeException(($message !== '' ? $message . ': ' : '')
                . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
    }

    function assertTrue(bool $condition, string $message = ''): void
    {
        if (!$condition) {
            throw new \RuntimeException($message !== '' ? $message : 'Condition is false');
        }
    }

    function expectException(callable $operation, string $class): \Throwable
    {
        try {
            $operation();
        } catch (\Throwable $exception) {
            if (!$exception instanceof $class) {
                throw new \RuntimeException("Expected {$class}, got " . $exception::class, 0, $exception);
            }

            return $exception;
        }

        throw new \RuntimeException("Expected {$class}, no exception was thrown");
    }
}
