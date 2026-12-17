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
    }
}

namespace Bitrix\Main\Type {
    class DateTime extends \DateTime
    {
    }

    class Date extends \DateTime
    {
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

    class EnumerationField extends BaseField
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

        private static function normalizeValues(array $values): array
        {
            return array_map(
                fn(mixed $value): mixed => $value instanceof \DateTimeInterface
                    ? $value->format('Y-m-d H:i:s')
                    : $value,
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
}

namespace Enplus\Tests {
    use Bitrix\Main\Application;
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
        Debug::$records = [];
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

        return $pdo;
    }

    function insertStock(\PDO $pdo, string $date, int $total, int $reserved, int $available): void
    {
        $statement = $pdo->prepare(
            'INSERT INTO b_enplus_card_stock (STOCK_DATE, TOTAL, RESERVED, AVAILABLE) VALUES (?, ?, ?, ?)'
        );
        $statement->execute([$date, $total, $reserved, $available]);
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
