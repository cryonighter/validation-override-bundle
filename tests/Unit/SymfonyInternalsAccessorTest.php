<?php

namespace Cryonighter\ValidationOverrideBundle\Tests\Unit;

use Cryonighter\ValidationOverrideBundle\Validator\SymfonyInternalsAccessor;
use LogicException;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Component\Validator\Mapping\Factory\MetadataFactoryInterface;
use Symfony\Component\Validator\Mapping\MetadataInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ContextualValidatorInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class SymfonyInternalsAccessorTest extends TestCase
{
    #[DoesNotPerformAssertions]
    public function testExtractMetadataFactoryFromRealValidator(): void
    {
        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();

        SymfonyInternalsAccessor::extractMetadataFactory($validator);
    }

    public function testReplaceMetadataFactory(): void
    {
        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();

        $newFactory = $this->createMock(MetadataFactoryInterface::class);

        SymfonyInternalsAccessor::replaceMetadataFactory($validator, $newFactory);

        $extracted = SymfonyInternalsAccessor::extractMetadataFactory($validator);

        $this->assertSame($newFactory, $extracted);
    }

    public function testThrowsRuntimeExceptionIfStructureChanged(): void
    {
        // Симулируем валидатор без MetadataFactory внутри
        $brokenValidator = new class implements ValidatorInterface {
            public function validate(mixed $value, mixed $constraints = null, mixed $groups = null): ConstraintViolationListInterface {
                return new ConstraintViolationList();
            }
            public function validateProperty(object $object, string $propertyName, mixed $groups = null): ConstraintViolationListInterface {
                return new ConstraintViolationList();
            }
            public function validatePropertyValue(object|string $objectOrClass, string $propertyName, mixed $value, mixed $groups = null): ConstraintViolationListInterface {
                return new ConstraintViolationList();
            }
            public function startContext(): ContextualValidatorInterface {
                throw new LogicException();
            }
            public function inContext(ExecutionContextInterface $context): ContextualValidatorInterface {
                throw new LogicException();
            }
            public function getMetadataFactory(): MetadataFactoryInterface {
                throw new LogicException();
            }
            public function hasMetadataFor(mixed $value): bool {
                return false;
            }
            public function getMetadataFor(mixed $value): MetadataInterface
            {
                throw new LogicException();
            }
        };

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/MetadataFactoryInterface/');

        SymfonyInternalsAccessor::extractMetadataFactory($brokenValidator);
    }
}
