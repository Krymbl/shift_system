<?php

declare(strict_types=1);

namespace App\WorkOrder\Dto;

use App\WorkOrder\Entity\WorkOrderProduct;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Positive;
use Symfony\Component\Validator\Constraints\Regex;

final class WorkOrderProductSaveDto
{
    #[NotBlank(message: 'Введите количество')]
    #[Regex(pattern: '/^\d{1,7}(?:\.\d{1,3})?$/D', message: 'Введите до семи цифр до запятой и до трёх после')]
    #[Positive(message: 'Количество должно быть больше нуля')]
    // phpcs:disable PSR2.Classes.PropertyDeclaration -- PHP 8.4 property hook
    public ?string $quantity = null {
        set => $value === null ? null : str_replace(',', '.', trim($value));
    }
    // phpcs:enable PSR2.Classes.PropertyDeclaration

    #[NotNull(message: 'Выберите заказ', groups: ['create', 'edit'])]
    public ?int $workOrderId = null;

    #[NotNull(message: 'Выберите товар')]
    public ?int $productId = null;
    public ?string $expectedPrice = null;
    public ?string $originalQuantity = null;
    public ?string $productLabel = null;

    public static function fromWorkOrderProduct(WorkOrderProduct $workOrderProduct): self
    {
        $dto = new self();
        $dto->originalQuantity = $workOrderProduct->getQuantity();
        $dto->quantity = str_contains($dto->originalQuantity, '.')
            ? rtrim(rtrim($dto->originalQuantity, '0'), '.')
            : $dto->originalQuantity;
        $dto->workOrderId = $workOrderProduct->getWorkOrder()->getId();
        $product = $workOrderProduct->getProduct();
        $dto->productId = $product->getId();
        $dto->productLabel = $product->getName()
            . ' · ' . ($product->getArticle() ?? '№ ' . $dto->productId)
            . ' · ' . $product->getUnit()->getTitle();

        return $dto;
    }
}
