<?php

declare(strict_types=1);

namespace App\Catalog\Dto;

use App\Catalog\Enum\ProductUnit;
use Symfony\Component\Validator\Constraints as Assert;

final class ProductSaveDto
{
    public ?string $article = null;

    #[Assert\NotBlank(message: 'Название обязательно')]
    public ?string $name = null;

    public ?string $description = null;

    #[Assert\NotBlank(message: 'Стоимость обязательна')]
    #[Assert\GreaterThanOrEqual(value: 0, message: 'Стоимость не должна быть отрицательной')]
    public ?int $price = null;

    #[Assert\NotBlank(message: 'Единица измерения обязательна')]
    public ?ProductUnit $unit = null;

}
