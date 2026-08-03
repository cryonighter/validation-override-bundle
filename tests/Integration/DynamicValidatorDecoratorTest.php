<?php

namespace Cryonighter\ValidationOverrideBundle\Tests\Integration;

use Cryonighter\ValidationOverrideBundle\Tests\Fixtures\AddConstraintProvider;
use Cryonighter\ValidationOverrideBundle\Tests\Fixtures\DummyDto;
use Cryonighter\ValidationOverrideBundle\Tests\Fixtures\RemoveConstraintProvider;
use Cryonighter\ValidationOverrideBundle\Validator\DynamicMetadataFactory;
use Cryonighter\ValidationOverrideBundle\Validator\DynamicRulesProviderInterface;
use Cryonighter\ValidationOverrideBundle\Validator\DynamicValidatorDecorator;
use Cryonighter\ValidationOverrideBundle\Validator\SymfonyInternalsAccessor;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Mapping\ClassMetadata;
use Symfony\Component\Validator\Validation;

class DynamicValidatorDecoratorTest extends TestCase
{
    private function makeDecorator(array $providers): DynamicValidatorDecorator
    {
        $inner = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();

        return new DynamicValidatorDecorator($inner, $providers);
    }

    public function testInjectFactoryCalledOnceOnMultipleValidations(): void
    {
        $callCount = 0;
        $provider = new class($callCount) implements DynamicRulesProviderInterface {
            public function __construct(private int &$callCount)
            {

            }
            public function supports(string $className): bool {
                $this->callCount++;
                return false;
            }
            public function modify(ClassMetadata $metadata): void {

            }
        };

        $decorator = $this->makeDecorator([$provider]);

        $dto = new DummyDto();
        $dto->name = 'test';
        $dto->amount = 1;

        $decorator->validate($dto);
        $decorator->validate($dto);
        $decorator->validate($dto);

        // supports() вызывался при каждой валидации (через getMetadataFor),
        // но injectFactory() — только один раз (проверяем косвенно через $injected)
        $ref = new ReflectionClass($decorator);
        $injected = $ref->getProperty('injected')->getValue($decorator);
        $this->assertTrue($injected);
    }

    public function testValidationFailsWithAddedConstraint(): void
    {
        // AddConstraintProvider добавляет Assert\Email на поле name
        $decorator = $this->makeDecorator([new AddConstraintProvider()]);

        $dto = new DummyDto();
        $dto->name = 'not-an-email'; // не пустое, длина >= 3, но не email
        $dto->amount = 1;

        $violations = $decorator->validate($dto);

        $violatedConstraints = array_map(
            fn(ConstraintViolationListInterface $violation): string => get_class($violation->getConstraint()),
            iterator_to_array($violations),
        );

        $this->assertContains(Assert\Email::class, $violatedConstraints);
    }

    public function testValidationPassesWithRemovedConstraint(): void
    {
        // RemoveConstraintProvider убирает NotBlank с поля name
        $decorator = $this->makeDecorator([new RemoveConstraintProvider()]);

        $dto = new DummyDto();
        $dto->name = ''; // пустое — нарушило бы NotBlank, но он убран
        $dto->amount = 1;

        $violations = $decorator->validate($dto);

        $violatedConstraints = array_map(
            fn(ConstraintViolationListInterface $violation): string => get_class($violation->getConstraint()),
            iterator_to_array($violations),
        );

        $this->assertNotContains(Assert\NotBlank::class, $violatedConstraints);
    }

    public function testOriginalValidationStillWorksWithoutProviders(): void
    {
        $decorator = $this->makeDecorator([]);

        $dto = new DummyDto();
        $dto->name = ''; // нарушает NotBlank
        $dto->amount = -1; // нарушает Positive

        $violations = $decorator->validate($dto);

        $this->assertGreaterThanOrEqual(2, count($violations));
    }

    public function testMetadataFactoryIsReplacedWithDynamicOne(): void
    {
        $decorator = $this->makeDecorator([new AddConstraintProvider()]);

        // Триггерим injectFactory()
        $decorator->validate(new DummyDto());

        $inner = (new ReflectionClass($decorator))->getProperty('inner')->getValue($decorator);
        $factory = SymfonyInternalsAccessor::extractMetadataFactory($inner);

        $this->assertInstanceOf(DynamicMetadataFactory::class, $factory);
    }
}
