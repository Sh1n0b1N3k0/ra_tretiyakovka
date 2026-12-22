<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Controller;

use Beta\Enplus\Booking\Access\ActionDictionary;
use Beta\Enplus\Booking\Access\BookingAccessController;
use Beta\Enplus\Booking\Controller\Filter\Access;
use Beta\Enplus\Booking\Model\AccessLogTable;
use Bitrix\Main\AccessDeniedException;
use Bitrix\Main\Context;
use Bitrix\Main\Engine\Controller;
use Bitrix\Main\Error;
use Bitrix\Main\Type\DateTime;
use LogicException;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

abstract class BaseController extends Controller
{
    private ?array $accessMap = null;
    private array $authorizedActions = [];

    abstract protected function actionDefinitions(): array;

    /**
     * Ядро Битрикса вызывает этот метод для исключения, выброшенного из action.
     * Штатная реализация кладёт в ответ `Error($message, $exceptionCode)` с числовым кодом 0.
     * Здесь исключения модуля превращаются в ошибки со строковым машинным `code`,
     * деталями в `customData` и всеми причинами валидации (docs/specs/api.md, §1.4).
     * HTTP-статус не меняется: бизнес-ошибки — 200 + `status=error`, отказ в доступе — 403
     * (выставляется в deny()).
     */
    protected function runProcessingException(\Throwable $e): void
    {
        $errors = ErrorMapper::map($e);
        if ($errors === null) {
            if (method_exists(parent::class, 'runProcessingException')) {
                parent::runProcessingException($e);
            } else {
                $this->addError(new Error($e->getMessage(), $e->getCode()));
            }

            return;
        }

        foreach ($errors as $error) {
            $this->addError(new Error($error['message'], $error['code'], $error['customData'] ?: null));
        }
    }

    final public function configureActions(): array
    {
        $definitions = $this->actionDefinitions();
        $actionNames = $this->discoverActionNames();
        $missing = array_diff($actionNames, array_keys($definitions));
        $unknown = array_diff(array_keys($definitions), $actionNames);
        if ($missing !== [] || $unknown !== []) {
            throw new LogicException(
                'Action access map mismatch for ' . static::class
                . ($missing !== [] ? '; missing: ' . implode(', ', $missing) : '')
                . ($unknown !== [] ? '; unknown: ' . implode(', ', $unknown) : '')
            );
        }

        $permissions = array_values((new ReflectionClass(ActionDictionary::class))->getConstants());
        $configured = [];
        $this->accessMap = [];
        foreach ($definitions as $action => $definition) {
            $permission = $definition['permission'] ?? null;
            if (!is_string($permission) || !in_array($permission, $permissions, true)) {
                throw new LogicException('Secure permission is not defined for ' . static::class . '::' . $action);
            }

            $endpoint = $definition['endpoint'] ?? $this->defaultEndpoint($action);
            if (!is_string($endpoint) || $endpoint === '') {
                throw new LogicException('Access endpoint is not defined for ' . static::class . '::' . $action);
            }

            $prefilters = $definition['prefilters'] ?? [];
            if (!is_array($prefilters)) {
                throw new LogicException('Prefilters must be an array for ' . static::class . '::' . $action);
            }

            unset($definition['permission'], $definition['endpoint'], $definition['prefilters']);
            array_unshift($prefilters, new Access($this, $action));
            $definition['prefilters'] = $prefilters;
            $configured[$action] = $definition;
            $this->accessMap[$action] = ['permission' => $permission, 'endpoint' => $endpoint];
        }

        return $configured;
    }

    final public function authorizeAction(string $action): void
    {
        if ($this->accessMap === null) {
            $this->configureActions();
        }
        if (!isset($this->accessMap[$action])) {
            throw new LogicException('Action is not protected: ' . $action);
        }

        $userId = (int)$this->getCurrentUser()->getId();
        $cacheKey = $userId . ':' . $action;
        if (isset($this->authorizedActions[$cacheKey])) {
            return;
        }

        $access = $this->accessMap[$action];
        if (!BookingAccessController::can($userId, $access['permission'])) {
            $this->deny($userId, $access['endpoint']);
        }

        $this->authorizedActions[$cacheKey] = true;
    }

    final protected function requirePermission(string $permission, string $endpoint): void
    {
        $userId = (int)$this->getCurrentUser()->getId();
        if (!BookingAccessController::can($userId, $permission)) {
            $this->deny($userId, $endpoint);
        }
    }

    private function deny(int $userId, string $endpoint): void
    {
        date_default_timezone_set('Europe/Moscow');

        $result = AccessLogTable::add([
            'USER_ID' => $userId,
            'ENDPOINT' => $endpoint,
            'LOG_TIME' => new DateTime(),
            'IP' => substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
            'USER_AGENT' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 512),
        ]);
        if (!$result->isSuccess()) {
            throw new RuntimeException(implode('; ', $result->getErrorMessages()));
        }

        Context::getCurrent()->getResponse()->setStatus(403);
        throw new AccessDeniedException('Access denied');
    }

    private function discoverActionNames(): array
    {
        $reflection = new ReflectionClass(static::class);
        $actions = [];
        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $declaringClass = $method->getDeclaringClass()->getName();
            if ($declaringClass === self::class
                || !is_a($declaringClass, self::class, true)
                || !str_ends_with($method->getName(), 'Action')
            ) {
                continue;
            }
            $actions[] = substr($method->getName(), 0, -6);
        }

        sort($actions);
        return $actions;
    }

    private function defaultEndpoint(string $action): string
    {
        $controller = (new ReflectionClass(static::class))->getShortName();
        $controller = substr($controller, 0, -10);

        return lcfirst($controller) . '.' . $action;
    }
}
