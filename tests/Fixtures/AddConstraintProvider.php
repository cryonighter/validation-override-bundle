<?php

namespace Cryonighter\ValidationOverrideBundle\Tests\Fixtures;

use Cryonighter\ValidationOverrideBundle\Validator\DynamicRulesProviderInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Mapping\ClassMetadata;

/**
 * Провайдер для тестов: добавляет Assert\Email на поле name.
 */
class AddConstraintProvider implements DynamicRulesProviderInterface
{
    public function supports(string $className): bool
    {
        return $className === DummyDto::class;
    }

    public function modify(ClassMetadata $metadata): void
    {
        $metadata->addPropertyConstraint('name', new Assert\Email());
    }
}
