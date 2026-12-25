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
    #[Regex(pattern: '/^\d{1,7}(?:\.\d{1,3})?$/D', message: 'Укажите не более трёх знаков после запятой')]
    #[Positive(message: 'Количество должно быть больше нуля')]
    public ?string $quantity = null {
        set => $value === null ? null : str_replace(',', '.', trim($value));
    }

    #[NotNull(message: 'Выберите заказ')]
    public ?int $workOrderId = null;

    #[NotNull(message: 'Выберите товар')]
    public ?int $productId = null;
    public ?string $productLabel = null;

    public static function fromWorkOrderProduct(WorkOrderProduct $workOrderProduct): self
    {
        $dto = new self();
        $dto->quantity = $workOrderProduct->getQuantity();
        $dto->workOrderId = $workOrderProduct->getWorkOrder()->getId();
        $product = $workOrderProduct->getProduct();
        $dto->productId = $product->getId();
        $dto->productLabel = $product->getName()
            . ' · ' . ($product->getArticle() ?? '№ ' . $dto->productId)
            . ' · ' . $product->getUnit()->getTitle();

        return $dto;
    }
}
