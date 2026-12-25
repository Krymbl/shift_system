<?php

declare(strict_types=1);

namespace App\Catalog\Dto\Filter;

use App\Catalog\Enum\ProductUnit;
use App\Common\Dto\Filter\AbstractFilterDto;

final class ProductFilterDto extends AbstractFilterDto
{
    public const array SORT_FIELDS = [
        'name' => 'Название',
        'article' => 'Артикул',
        'price' => 'Цена',
        'createdAt' => 'Дата создания',
    ];

    public ?int $productId = null;
    public ?bool $active = null;
    public ?ProductUnit $unit = null;
}
