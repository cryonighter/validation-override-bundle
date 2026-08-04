<?php

namespace Cryonighter\ValidationOverrideBundle\Tests\Integration;

use Cryonighter\ValidationOverrideBundle\Tests\Fixtures\DummyDto;
use Cryonighter\ValidationOverrideBundle\Tests\Fixtures\AddConstraintProvider;
use Cryonighter\ValidationOverrideBundle\Tests\Fixtures\RemoveAllConstraintProvider;
use Cryonighter\ValidationOverrideBundle\Validator\DynamicValidatorDecorator;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Middleware\ValidationMiddleware;
use Symfony\Component\Messenger\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validation;

class MessengerValidationMiddlewareTest extends TestCase
{
    public function testMiddlewareUsesDecoratedValidator(): void
    {
        $inner = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();

        $decorator = new DynamicValidatorDecorator($inner, [new AddConstraintProvider()]);

        $middleware = new ValidationMiddleware($decorator);

        $dto = new DummyDto();
        $dto->name = 'not-an-email'; // нарушает Assert\Email добавленный провайдером
        $dto->amount = 1;

        $envelope = new Envelope($dto);

        $this->expectException(ValidationFailedException::class);

        $middleware->handle($envelope, new class implements StackInterface {
            public function next(): MiddlewareInterface
            {
                return new class implements MiddlewareInterface {
                    public function handle(Envelope $envelope, StackInterface $stack): Envelope
                    {
                        return $envelope;
                    }
                };
            }
        });
    }

    #[DoesNotPerformAssertions]
    public function testMiddlewarePassesWhenProviderRemovesViolatingConstraint(): void
    {
        $inner = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();

        $decorator = new DynamicValidatorDecorator(
            $inner,
            [new RemoveAllConstraintProvider()],
        );

        $middleware = new ValidationMiddleware($decorator);

        $dto = new DummyDto();
        $dto->name = ''; // нарушило бы NotBlank, но провайдер его убирает
        $dto->amount = 1;

        $envelope = new Envelope($dto);

        $middleware->handle($envelope, new class implements StackInterface {
            public function next(): MiddlewareInterface
            {
                return new class implements MiddlewareInterface {
                    public function handle(Envelope $envelope, StackInterface $stack): Envelope
                    {
                        return $envelope;
                    }
                };
            }
        });
    }
}
