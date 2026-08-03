<?php

namespace Cryonighter\ValidationOverrideBundle;

use Cryonighter\ValidationOverrideBundle\Validator\DynamicRulesProviderInterface;
use Cryonighter\ValidationOverrideBundle\Validator\DynamicValidatorDecorator;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

class ValidationOverrideBundle extends AbstractBundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        // Автоматически тегуем все реализации DynamicRulesProviderInterface
        $container->registerForAutoconfiguration(DynamicRulesProviderInterface::class)
            ->addTag('cryonighter.validation_override.rules_provider');
    }

    public function loadExtension(array $config, ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        $container->register(DynamicValidatorDecorator::class)
            ->setDecoratedService('validator')
            ->setArguments([
                new Reference(DynamicValidatorDecorator::class . '.inner'),
                new TaggedIteratorArgument('cryonighter.validation_override.rules_provider'),
            ])
            ->setAutowired(false)
            ->setPublic(false);
    }
}
