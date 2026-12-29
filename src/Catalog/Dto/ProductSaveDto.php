<?php

declare(strict_types=1);

namespace App\Catalog\Dto;

use App\Catalog\Entity\Product;
use App\Catalog\Enum\ProductUnit;
use App\Common\Util\Normalizer;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[UniqueEntity(
    fields: ['article'],
    message: 'Товар с таким артикулом уже существует',
    entityClass: Product::class,
    errorPath: 'article',
    identifierFieldNames: ['id'],
)]
final class ProductSaveDto
{
    public ?int $id = null;

    #[Assert\Length(max: 50, maxMessage: 'Артикул не должен превышать {{ limit }} символов')]
    // phpcs:disable PSR2.Classes.PropertyDeclaration -- PHP 8.4 property hook
    public ?string $article = null {
        set => Normalizer::normalizeArticle($value);
    }
    // phpcs:enable PSR2.Classes.PropertyDeclaration

    #[Assert\NotBlank(message: 'Название обязательно')]
    #[Assert\Length(
        min: 3,
        max: 255,
        minMessage: 'Название не меньше {{ limit }} символов',
        maxMessage: 'Название не больше {{ limit }} символов',
    )]
    public ?string $name = null;

    #[Assert\Length(max: 2000, maxMessage: 'Описание не больше {{ limit }} символов')]
    public ?string $description = null;

    #[Assert\NotNull(message: 'Стоимость обязательна')]
    #[Assert\PositiveOrZero(message: 'Стоимость не должна быть отрицательной')]
    #[Assert\LessThanOrEqual(10000000, message: 'Сумма не должна превышать 100 000,00 рублей')]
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
