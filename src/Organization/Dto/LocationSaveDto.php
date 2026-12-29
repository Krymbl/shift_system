<?php

declare(strict_types=1);

namespace App\Organization\Dto;

use App\Common\Util\Normalizer;
use App\Common\Validator\Phone;
use App\Organization\Entity\Location;
use Symfony\Component\Validator\Constraints as Assert;

final class LocationSaveDto
{
    #[Assert\NotBlank(message: 'Название обязательно')]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Название должно содержать не больше {{ limit }} символов',
    )]
    public ?string $name = null;

    #[Assert\NotBlank(message: 'Адрес обязателен')]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Адрес должен содержать не больше {{ limit }} символов',
    )]
    public ?string $address = null;

    #[Phone]
    // phpcs:disable PSR2.Classes.PropertyDeclaration -- PHP 8.4 property hook
    public ?string $phone = null {
        set => Normalizer::normalizePhone($value);
    }
    // phpcs:enable PSR2.Classes.PropertyDeclaration

    public static function fromLocation(Location $location): self
    {
        $dto = new self();
        $dto->name = $location->getName();
        $dto->address = $location->getAddress();
        $dto->phone = $location->getPhone();

        return $dto;
    }
}
