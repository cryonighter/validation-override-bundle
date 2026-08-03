<?php

namespace Cryonighter\ValidationOverrideBundle\Validator;

use ReflectionClass;
use RuntimeException;
use Symfony\Component\Validator\Mapping\Factory\MetadataFactoryInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Утилитарный класс для доступа к приватным внутренностям валидатора Symfony.
 *
 * ─── ВНИМАНИЕ ───────────────────────────────────────────────────────────────
 * Этот класс использует рефлексию над ПРИВАТНЫМИ свойствами внутренних классов
 * Symfony. Это намеренное решение — см. DynamicValidatorDecorator для контекста.
 *
 * Совместимость проверена с symfony/validator ^8.0.
 * При обновлении Symfony в первую очередь проверяйте этот класс — см. UPGRADE.md.
 * ────────────────────────────────────────────────────────────────────────────
 *
 * Проверяемые внутренние свойства:
 *   - TraceableValidator::$validator (или $decorated, $inner как fallback)
 *   - RecursiveValidator::$metadataFactory (свойство типа MetadataFactoryInterface)
 */
final class SymfonyInternalsAccessor
{
    /**
     * Имена свойств, в которых TraceableValidator и другие декораторы
     * хранят внутренний (декорируемый) валидатор.
     * Перечислены в порядке приоритета проверки.
     */
    private const INNER_VALIDATOR_PROPERTY_NAMES = ['validator', 'decorated', 'inner'];

    /**
     * Извлекает MetadataFactory из внутренностей валидатора.
     *
     * Алгоритм спуска:
     *   1. Берём $validator (может быть TraceableValidator или любой другой декоратор)
     *   2. Ищем свойство типа ValidatorInterface — спускаемся на уровень глубже
     *   3. Повторяем пока не дойдём до RecursiveValidator (у него нет такого свойства)
     *   4. Ищем свойство типа MetadataFactoryInterface — это и есть нужная фабрика
     *
     * @throws RuntimeException если структура валидатора изменилась и фабрику найти не удалось
     */
    public static function extractMetadataFactory(ValidatorInterface $validator): MetadataFactoryInterface
    {
        $target = self::unwrapToRecursiveValidator($validator);

        foreach ((new ReflectionClass($target))->getProperties() as $prop) {
            $value = $prop->getValue($target);

            if ($value instanceof MetadataFactoryInterface) {
                return $value;
            }
        }

        throw new RuntimeException(
            sprintf(
                'Could not find a property of type "%s" in "%s". '
                . 'The internal structure of symfony/validator may have changed. '
                . 'Please check UPGRADE.md and verify compatibility with the current Symfony version.',
                MetadataFactoryInterface::class,
                get_class($target),
            ),
        );
    }

    /**
     * Подменяет MetadataFactory внутри валидатора.
     *
     * @throws RuntimeException если структура валидатора изменилась и фабрику найти не удалось
     */
    public static function replaceMetadataFactory(
        ValidatorInterface $validator,
        MetadataFactoryInterface $factory,
    ): void {
        $target = self::unwrapToRecursiveValidator($validator);
        $ref = new ReflectionClass($target);

        foreach ($ref->getProperties() as $prop) {
            if ($prop->getValue($target) instanceof MetadataFactoryInterface) {
                $prop->setValue($target, $factory);
                return;
            }
        }

        throw new RuntimeException(
            sprintf(
                'Could not replace a property of type "%s" in "%s". '
                . 'The internal structure of symfony/validator may have changed. '
                . 'Please check UPGRADE.md and verify compatibility with the current Symfony version.',
                MetadataFactoryInterface::class,
                get_class($target),
            ),
        );
    }

    /**
     * Спускается сквозь цепочку декораторов (TraceableValidator и др.)
     * до RecursiveValidator — объекта, непосредственно содержащего MetadataFactory.
     *
     * Останавливается когда ни одно из известных свойств-обёрток
     * не содержит ValidatorInterface.
     */
    private static function unwrapToRecursiveValidator(ValidatorInterface $validator): ValidatorInterface
    {
        $target = $validator;

        do {
            $ref = new ReflectionClass($target);
            $found = false;

            foreach (self::INNER_VALIDATOR_PROPERTY_NAMES as $propName) {
                if (!$ref->hasProperty($propName)) {
                    continue;
                }

                $next = $ref->getProperty($propName)->getValue($target);

                if ($next instanceof ValidatorInterface) {
                    $target = $next;
                    $found = true;
                    break;
                }
            }
        } while ($found);

        return $target;
    }
}
