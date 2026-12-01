<?php

declare(strict_types=1);

namespace App\Catalog\Dto;

use App\Catalog\Entity\Product;
use App\Catalog\Enum\ProductUnit;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[UniqueEntity(
    fields: ['article'],
    message: 'Товар с таким артикулем уже создан',
    entityClass: Product::class,
    errorPath: 'article',
    identifierFieldNames: ['id'],
)]
final class ProductSaveDto
{
    public ?int $id = null;

    #[Assert\LessThanOrEqual(value: 50, message: 'Длина артикуля не больше {{ limit }} символов')]
    public ?string $article = null;

    #[Assert\NotBlank(message: 'Название обязательно')]
    #[Assert\Length(
        min: 3,
        max: 255,
        minMessage: 'Название не меньше {{ limit }} символов',
        maxMessage: 'Название не больше {{ limit }} символов',
    )]
    public ?string $name = null;

    #[Assert\LessThanOrEqual(value: 2000, message: 'Описание не больше {{ limit }} символов')]
    public ?string $description = null;

    #[Assert\NotBlank(message: 'Стоимость обязательна')]
    #[Assert\GreaterThanOrEqual(value: 0, message: 'Стоимость не должна быть отрицательной')]
    public ?int $price = null;

    #[Assert\NotBlank(message: 'Единица измерения обязательна')]
    public ?ProductUnit $unit = null;


    public static function fromProduct(Product $product): self
    {
        $dto = new self();
        $dto->id = $product->getId();
        $dto->article = $product->getArticle();
        $dto->name = $product->getName();
        $dto->description = $product->getDescription();
        $dto->price = $product->getPrice();
        $dto->unit = $product->getUnit();

        return $dto;
    }
}
