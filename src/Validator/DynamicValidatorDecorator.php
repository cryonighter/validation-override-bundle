<?php

namespace Cryonighter\ValidationOverrideBundle\Validator;

use ReflectionClass;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Component\Validator\Mapping\Factory\MetadataFactoryInterface;
use Symfony\Component\Validator\Mapping\MetadataInterface;
use Symfony\Component\Validator\Validator\ContextualValidatorInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Декоратор ValidatorInterface через __call — не зависит от конкретных сигнатур методов.
 * Реализует интерфейс через явный список методов только там, где это необходимо для DI.
 */
/**
 * Декоратор сервиса validator, обеспечивающий динамическую модификацию правил валидации.
 *
 * ─── Проблема ───────────────────────────────────────────────────────────────
 *
 * Symfony строит граф валидатора через ValidatorBuilder внутри фабричного метода,
 * поэтому LazyLoadingMetadataFactory не существует как отдельный сервис в DI-контейнере
 * и не может быть декорирована стандартным способом (через decorates: в services.yaml).
 *
 * ─── Решение ────────────────────────────────────────────────────────────────
 *
 * Данный класс декорирует сам сервис validator (ValidatorInterface).
 * При первом обращении к любому методу валидации он выполняет injectFactory() —
 * хирургически подменяет LazyLoadingMetadataFactory на DynamicMetadataFactory
 * внутри уже собранного RecursiveValidator через рефлексию.
 *
 * После этой операции все последующие вызовы validator->validate() прозрачно
 * работают через DynamicMetadataFactory, которая применяет правила провайдеров.
 *
 * ─── Граф зависимостей ──────────────────────────────────────────────────────
 *
 *   validator (DI)
 *     └── DynamicValidatorDecorator         ← этот класс
 *           └── TraceableValidator (inner)  ← оригинальный validator
 *                 └── RecursiveValidator
 *                       └── DynamicMetadataFactory     ← подменяется через рефлексию
 *                             └── LazyLoadingMetadataFactory (оригинал)
 *
 * ─── Про __call ─────────────────────────────────────────────────────────────
 *
 * ValidatorInterface содержит методы, сигнатуры которых могут отличаться
 * между версиями Symfony. Чтобы не привязываться к конкретным сигнатурам,
 * все методы объявлены с параметрами типа mixed и делегируются в inner напрямую.
 * Метод __call служит страховкой на случай появления новых методов в интерфейсе.
 */
class DynamicValidatorDecorator implements ValidatorInterface
{
    /**
     * Флаг, предотвращающий повторное выполнение injectFactory().
     * Подмена фабрики должна происходить ровно один раз за время жизни сервиса.
     */
    private bool $injected = false;

    /**
     * @param ValidatorInterface                      $inner     Оригинальный валидатор (TraceableValidator → RecursiveValidator)
     * @param iterable<DynamicRulesProviderInterface> $providers Провайдеры правил валидации
     */
    public function __construct(
        private readonly ValidatorInterface $inner,
        private readonly iterable $providers,
    ) {}

    /**
     * Хирургически подменяет MetadataFactory внутри RecursiveValidator.
     *
     * Алгоритм:
     *   1. Начинаем с $this->inner (TraceableValidator)
     *   2. Рекурсивно спускаемся по свойствам типа ValidatorInterface,
     *      пока не доберёмся до RecursiveValidator (у него нет такого свойства)
     *   3. Ищем в RecursiveValidator свойство типа MetadataFactoryInterface
     *   4. Оборачиваем найденную фабрику в DynamicMetadataFactory
     *   5. Записываем обёртку обратно через рефлексию
     *
     * Метод вызывается один раз — при первом обращении к любому методу валидации.
     * Все последующие вызовы пропускаются благодаря флагу $injected.
     */
    private function injectFactory(): void
    {
        if ($this->injected) {
            return;
        }

        $this->injected = true;

        // Проходим сквозь TraceableValidator → RecursiveValidator
        $target = $this->inner;

        do {
            $ref = new ReflectionClass($target);
            $found = false;

            foreach (['validator', 'decorated', 'inner'] as $propName) {
                if ($ref->hasProperty($propName)) {
                    $next = $ref->getProperty($propName)->getValue($target);

                    if ($next instanceof ValidatorInterface) {
                        $target = $next;
                        $found = true;
                        break;
                    }
                }
            }
        } while ($found);

        // $target — RecursiveValidator, ищем свойство с MetadataFactory
        $ref = new ReflectionClass($target);
        foreach ($ref->getProperties() as $prop) {
            $value = $prop->getValue($target);

            if ($value instanceof MetadataFactoryInterface) {
                $prop->setValue($target, new DynamicMetadataFactory($value, $this->providers));
                return;
            }
        }
    }

    /**
     * Страховочный прокси для методов, не объявленных явно.
     * Гарантирует, что injectFactory() будет вызван перед любым методом валидации.
     */
    public function __call(string $name, array $arguments): mixed
    {
        $this->injectFactory();
        return $this->inner->$name(...$arguments);
    }

    // Явно делегируем все методы интерфейса через __call-совместимый прокси.
    // PHP требует их объявления — просто форвардим в inner.

    public function validate(mixed $value, mixed $constraints = null, mixed $groups = null): ConstraintViolationListInterface
    {
        $this->injectFactory();
        return $this->inner->validate($value, $constraints, $groups);
    }

    public function validateProperty(object $object, string $propertyName, mixed $groups = null): ConstraintViolationListInterface
    {
        $this->injectFactory();
        return $this->inner->validateProperty($object, $propertyName, $groups);
    }

    public function validatePropertyValue(object|string $objectOrClass, string $propertyName, mixed $value, mixed $groups = null): ConstraintViolationListInterface
    {
        $this->injectFactory();
        return $this->inner->validatePropertyValue($objectOrClass, $propertyName, $value, $groups);
    }

    public function startContext(): ContextualValidatorInterface
    {
        $this->injectFactory();
        return $this->inner->startContext();
    }

    public function inContext(ExecutionContextInterface $context): ContextualValidatorInterface
    {
        $this->injectFactory();
        return $this->inner->inContext($context);
    }

    public function getMetadataFactory(): MetadataFactoryInterface
    {
        $this->injectFactory();
        return $this->inner->getMetadataFactory();
    }

    public function hasMetadataFor(mixed $value): bool
    {
        $this->injectFactory();
        return $this->inner->hasMetadataFor($value);
    }

    public function getMetadataFor(mixed $value): MetadataInterface
    {
        $this->injectFactory();
        return $this->inner->getMetadataFor($value);
    }
}
