<?php

namespace Cryonighter\ValidationOverrideBundle\Tests\Fixtures;

use Cryonighter\ValidationOverrideBundle\Validator\DynamicRulesProviderInterface;
use ReflectionClass;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Mapping\ClassMetadata;
use Symfony\Component\Validator\Mapping\GenericMetadata;

/**
 * Провайдер для тестов: удаляет Assert\NotBlank с поля name.
 */
class RemoveAllConstraintProvider implements DynamicRulesProviderInterface
{
    public function supports(string $className): bool
    {
        return is_a($className, DummyDto::class, true);
    }

    public function modify(ClassMetadata $metadata): void
    {
        foreach ($metadata->getPropertyMetadata('name') as $memberMetadata) {
            // $constraints объявлено в GenericMetadata, поэтому берём рефлексию от него
            $ref = new ReflectionClass(GenericMetadata::class);

            $constraintsProp = $ref->getProperty('constraints');
            $filtered = array_values(
                array_filter(
                    $constraintsProp->getValue($memberMetadata),
                    fn($c): bool => !($c instanceof Assert\NotBlank) && !($c instanceof Assert\Length),
                ),
            );
            $constraintsProp->setValue($memberMetadata, $filtered);

            // constraintsByGroup тоже нужно синхронизировать
            $byGroupProp = $ref->getProperty('constraintsByGroup');
            $byGroup = $byGroupProp->getValue($memberMetadata);
            foreach ($byGroup as $group => $groupConstraints) {
                $byGroup[$group] = array_values(
                    array_filter(
                        $groupConstraints,
                        fn($c): bool => !($c instanceof Assert\NotBlank) && !($c instanceof Assert\Length),
                    ),
                );
            }
            $byGroupProp->setValue($memberMetadata, $byGroup);
        }
    }
}
