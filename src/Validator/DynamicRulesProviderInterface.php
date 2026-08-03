<?php

namespace Cryonighter\ValidationOverrideBundle\Validator;

use Symfony\Component\Validator\Mapping\ClassMetadata;

/**
 * Интерфейс провайдера динамических правил валидации.
 *
 * Провайдеры позволяют модифицировать правила валидации конкретного класса
 * непосредственно перед тем, как валидатор начнёт проверять данные.
 *
 * Каждый провайдер отвечает за один конкретный класс (или группу классов).
 * Symfony автоматически подхватывает все реализации этого интерфейса
 * через механизм тегов (_instanceof в services.yaml).
 *
 * Пример реализации:
 *
 *   class GatewayRulesProvider implements DynamicRulesProviderInterface
 *   {
 *       public function supports(string $className): bool
 *       {
 *           return $className === OrderRequest::class;
 *       }
 *
 *       public function modify(ClassMetadata $metadata): void
 *       {
 *           // Снять оригинальный констрейнт
 *           $this->removeConstraintFromProperty($metadata, 'amount', Assert\Positive::class);
 *
 *           // Добавить новый
 *           $metadata->addPropertyConstraint('amount', new Assert\Range(min: 100));
 *       }
 *   }
 */
interface DynamicRulesProviderInterface
{
    /**
     * Возвращает true, если этот провайдер умеет модифицировать правила для данного класса.
     *
     * @param string $className Полное имя класса (FQCN), например App\Dto\OrderRequest
     */
    public function supports(string $className): bool;

    /**
     * Модифицирует метаданные валидации: добавляет, удаляет или заменяет констрейнты.
     *
     * Вызывается только если supports() вернул true.
     * Изменения применяются к объекту $metadata напрямую — он передаётся по ссылке.
     *
     * @param ClassMetadata $metadata Метаданные класса с текущим набором констрейнтов
     */
    public function modify(ClassMetadata $metadata): void;
}
