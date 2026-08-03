<?php

namespace Cryonighter\ValidationOverrideBundle\Tests\Unit;

use Cryonighter\ValidationOverrideBundle\Tests\Fixtures\AddConstraintProvider;
use Cryonighter\ValidationOverrideBundle\Tests\Fixtures\DummyDto;
use Cryonighter\ValidationOverrideBundle\Tests\Fixtures\RemoveConstraintProvider;
use Cryonighter\ValidationOverrideBundle\Validator\DynamicMetadataFactory;
use Cryonighter\ValidationOverrideBundle\Validator\DynamicRulesProviderInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Mapping\ClassMetadata;
use Symfony\Component\Validator\Mapping\Factory\MetadataFactoryInterface;
use Symfony\Component\Validator\Mapping\MetadataInterface;

class DynamicMetadataFactoryTest extends TestCase
{
    private function makeInnerFactory(ClassMetadata $metadata): MetadataFactoryInterface
    {
        $inner = $this->createMock(MetadataFactoryInterface::class);
        $inner->method('getMetadataFor')->willReturn($metadata);
        $inner->method('hasMetadataFor')->willReturn(true);
        return $inner;
    }

    private function makeOriginalMetadata(): ClassMetadata
    {
        $metadata = new ClassMetadata(DummyDto::class);
        $metadata->addPropertyConstraint('name', new Assert\NotBlank());
        $metadata->addPropertyConstraint('name', new Assert\Length(min: 3));
        return $metadata;
    }

    public function testReturnsOriginalMetadataIfNoProviderMatches(): void
    {
        $original = $this->makeOriginalMetadata();
        $factory = new DynamicMetadataFactory(
            $this->makeInnerFactory($original),
            [], // нет провайдеров
        );

        $result = $factory->getMetadataFor(DummyDto::class);

        // Если провайдеров нет — возвращается оригинал без клонирования
        $this->assertSame($original, $result);
    }

    public function testCallsModifyWhenProviderSupports(): void
    {
        $original = $this->makeOriginalMetadata();
        $provider = new AddConstraintProvider();

        $factory = new DynamicMetadataFactory(
            $this->makeInnerFactory($original),
            [$provider],
        );

        $result = $factory->getMetadataFor(DummyDto::class);

        $this->assertInstanceOf(ClassMetadata::class, $result);

        $types = array_map(
            fn(object $constraint): string => get_class($constraint),
            $result->getPropertyMetadata('name')[0]->getConstraints(),
        );

        $this->assertContains(Assert\Email::class, $types);
    }

    public function testDoesNotCallModifyWhenProviderDoesNotSupport(): void
    {
        $original = $this->makeOriginalMetadata();

        $provider = $this->createMock(DynamicRulesProviderInterface::class);
        $provider->method('supports')->willReturn(false);
        $provider->expects($this->never())->method('modify');

        $factory = new DynamicMetadataFactory(
            $this->makeInnerFactory($original),
            [$provider],
        );

        $factory->getMetadataFor(DummyDto::class);
    }

    public function testDoesNotMutateOriginalMetadata(): void
    {
        $original = $this->makeOriginalMetadata();

        $originalConstraintsBefore = $original->getPropertyMetadata('name')[0]->getConstraints();
        $countBefore = count($originalConstraintsBefore);

        $factory = new DynamicMetadataFactory(
            $this->makeInnerFactory($original),
            [new AddConstraintProvider()],
        );

        $factory->getMetadataFor(DummyDto::class);

        // Оригинал не изменился
        $countAfter = count($original->getPropertyMetadata('name')[0]->getConstraints());
        $this->assertSame($countBefore, $countAfter);
    }

    public function testRemoveConstraintDoesNotMutateOriginal(): void
    {
        $original = $this->makeOriginalMetadata();
        $countBefore = count($original->getPropertyMetadata('name')[0]->getConstraints());

        $factory = new DynamicMetadataFactory(
            $this->makeInnerFactory($original),
            [new RemoveConstraintProvider()],
        );

        $result = $factory->getMetadataFor(DummyDto::class);

        // В клоне NotBlank убран
        $resultConstraints = $result->getPropertyMetadata('name')[0]->getConstraints();
        $resultTypes = array_map(fn(object $c): string => get_class($c), $resultConstraints);
        $this->assertNotContains(Assert\NotBlank::class, $resultTypes);

        // Оригинал не тронут
        $this->assertSame($countBefore, count($original->getPropertyMetadata('name')[0]->getConstraints()));
    }

    public function testPassesThroughNonClassMetadata(): void
    {
        $nonClassMetadata = $this->createMock(MetadataInterface::class);

        $inner = $this->createMock(MetadataFactoryInterface::class);
        $inner->method('getMetadataFor')->willReturn($nonClassMetadata);

        $provider = $this->createMock(DynamicRulesProviderInterface::class);
        $provider->expects($this->never())->method('supports');
        $provider->expects($this->never())->method('modify');

        $factory = new DynamicMetadataFactory($inner, [$provider]);
        $result = $factory->getMetadataFor('anything');

        $this->assertSame($nonClassMetadata, $result);
    }
}
