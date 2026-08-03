<?php

namespace Cryonighter\ValidationOverrideBundle\Validator;

use ReflectionClass;
use Symfony\Component\Validator\Mapping\Factory\MetadataFactoryInterface;
use Symfony\Component\Validator\Mapping\MetadataInterface;
use Symfony\Component\Validator\Mapping\ClassMetadata;

/**
 * Декоратор фабрики метаданных валидатора.
 *
 * В стандартном Symfony фабрика метаданных (LazyLoadingMetadataFactory) читает
 * констрейнты из PHP-атрибутов (#[Assert\...]), YAML/XML-файлов и статических методов,
 * после чего кэширует результат. Изменить эти правила после загрузки штатными
 * средствами невозможно.
 *
 * Данный класс оборачивает оригинальную фабрику и после получения метаданных
 * прогоняет их через цепочку провайдеров (DynamicRulesProviderInterface),
 * каждый из которых может добавить, удалить или заменить констрейнты
 * для своего класса.
 *
 * Встраивается в RecursiveValidator ЧЕРЕЗ РЕФЛЕКСИЮ — см. DynamicValidatorDecorator.
 *
 * Порядок работы при вызове getMetadataFor():
 *   1. Делегируем вызов во внутреннюю (оригинальную) фабрику — получаем ClassMetadata
 *      с оригинальными констрейнтами (из атрибутов, YAML и т.д.)
 *   2. Перебираем всех зарегистрированных провайдеров
 *   3. Если провайдер поддерживает данный класс (supports() = true) — вызываем modify()
 *   4. Возвращаем модифицированный объект ClassMetadata валидатору
 */
readonly class DynamicMetadataFactory implements MetadataFactoryInterface
{
    /** @param iterable<DynamicRulesProviderInterface> $providers */
    public function __construct(
        private MetadataFactoryInterface $inner,
        private iterable $providers,
    ) {
    }

    /**
     * Возвращает метаданные для указанного класса или объекта,
     * предварительно применив к ним все подходящие провайдеры правил.
     *
     * @param mixed $value Объект или имя класса (FQCN)
     */
    public function getMetadataFor(mixed $value): MetadataInterface
    {
        $originalMetadata = $this->inner->getMetadataFor($value);

        if (!$originalMetadata instanceof ClassMetadata) {
            return $originalMetadata;
        }

        $metadata = null;

        foreach ($this->providers as $provider) {
            if ($provider->supports($originalMetadata->getClassName())) {
                if ($metadata === null) {
                    $metadata = $this->cloneClassMetadata($originalMetadata);
                }

                $provider->modify($metadata);
            }
        }

        return $metadata ?? $originalMetadata;
    }

    public function hasMetadataFor(mixed $value): bool
    {
        return $this->inner->hasMetadataFor($value);
    }

    /**
     * Создаёт глубокую копию ClassMetadata через публичный API самого Symfony.
     *
     * Вместо ручного клонирования через рефлексию используем mergeConstraints() —
     * Symfony сам знает как правильно скопировать все вложенные объекты:
     * constraints клонируются, MemberMetadata клонируются, индексы синхронизируются.
     *
     * Стратегии и GroupSequence переносим отдельно через публичные геттеры/сеттеры,
     * так как mergeConstraints() их не покрывает полностью.
     */
    private function cloneClassMetadata(ClassMetadata $original): ClassMetadata
    {
        $metadata = new ClassMetadata($original->getClassName());

        // Переносим все констрейнты и PropertyMetadata/GetterMetadata через публичный API.
        // mergeConstraints() внутри клонирует каждый объект — оригинал в кэше не затрагивается.
        $metadata->mergeConstraints($original);

        // traversalStrategy переносится mergeConstraints() только если он не IMPLICIT,
        // дублируем через рефлексию для надёжности
        if ($original->getTraversalStrategy() !== $metadata->getTraversalStrategy()) {
            $ref = new ReflectionClass($metadata);
            $ref->getProperty('traversalStrategy')->setValue($metadata, $original->getTraversalStrategy());
        }

        // cascadingStrategy не переносится mergeConstraints() вовсе
        if ($original->getCascadingStrategy() !== $metadata->getCascadingStrategy()) {
            $ref ??= new ReflectionClass($metadata);
            $ref->getProperty('cascadingStrategy')->setValue($metadata, $original->getCascadingStrategy());
        }

        // groupSequence не переносится mergeConstraints()
        if ($original->hasGroupSequence()) {
            $metadata->setGroupSequence(clone $original->getGroupSequence());
        }

        return $metadata;
    }
}
