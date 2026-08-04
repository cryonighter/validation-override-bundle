<?php

namespace Cryonighter\ValidationOverrideBundle\Tests\Unit;

use Cryonighter\ValidationOverrideBundle\Tests\Fixtures\DummyDto;
use Cryonighter\ValidationOverrideBundle\Tests\Fixtures\RemoveConstraintProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Mapping\ClassMetadata;
use Symfony\Component\Validator\Mapping\GenericMetadata;

class RemoveConstraintProviderTest extends TestCase
{
    private function makeMetadata(): ClassMetadata
    {
        $metadata = new ClassMetadata(DummyDto::class);
        $metadata->addPropertyConstraint('name', new Assert\NotBlank());
        $metadata->addPropertyConstraint('name', new Assert\Length(min: 3));
        return $metadata;
    }

    private function getConstraints(ClassMetadata $metadata, string $property): array
    {
        $memberMetadata = $metadata->getPropertyMetadata($property)[0];
        $ref = new ReflectionClass(GenericMetadata::class);
        return $ref->getProperty('constraints')->getValue($memberMetadata);
    }

    private function getConstraintsByGroup(ClassMetadata $metadata, string $property): array
    {
        $memberMetadata = $metadata->getPropertyMetadata($property)[0];
        $ref = new ReflectionClass(GenericMetadata::class);
        return $ref->getProperty('constraintsByGroup')->getValue($memberMetadata);
    }

    public function testRemovesFromConstraints(): void
    {
        $metadata = $this->makeMetadata();
        (new RemoveConstraintProvider())->modify($metadata);

        $types = array_map(
            fn(object $constraint): string => get_class($constraint),
            $this->getConstraints($metadata, 'name'),
        );

        $this->assertNotContains(Assert\NotBlank::class, $types);
        $this->assertContains(Assert\Length::class, $types);
    }

    public function testRemovesFromConstraintsByGroup(): void
    {
        $metadata = $this->makeMetadata();
        (new RemoveConstraintProvider())->modify($metadata);

        $byGroup = $this->getConstraintsByGroup($metadata, 'name');

        foreach ($byGroup as $group => $constraints) {
            $types = array_map(fn(object $constraint): string => get_class($constraint), $constraints);
            $this->assertNotContains(
                Assert\NotBlank::class,
                $types,
                "NotBlank should be removed from group '$group'",
            );
        }
    }

    public function testConstraintsByGroupRemainsConsistentWithConstraints(): void
    {
        $metadata = $this->makeMetadata();
        (new RemoveConstraintProvider())->modify($metadata);

        $constraints = $this->getConstraints($metadata, 'name');
        $byGroup = $this->getConstraintsByGroup($metadata, 'name');

        $allInGroups = array_unique(array_merge(...array_values($byGroup)), SORT_REGULAR);

        // Каждый констрейнт из constraintsByGroup должен присутствовать в constraints
        foreach ($allInGroups as $groupConstraint) {
            $this->assertContains(
                $groupConstraint,
                $constraints,
                'constraintsByGroup contains a constraint not present in constraints array',
            );
        }
    }
}
