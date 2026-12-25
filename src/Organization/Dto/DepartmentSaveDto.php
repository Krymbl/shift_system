<?php

declare(strict_types=1);

namespace App\Organization\Dto;

use App\Organization\Entity\Department;
use Symfony\Component\Validator\Constraints as Assert;

final class DepartmentSaveDto
{
    #[Assert\NotBlank(message: 'Название обязательно')]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Название должно содержать не больше {{ limit }} символов',
    )]
    public ?string $name = null;

    #[Assert\NotBlank(message: 'Точка обязательна', groups: ['create'])]
    public ?int $locationId = null;
    public ?string $locationName = null;

    public static function fromDepartment(Department $department): self
    {
        $dto = new self();
        $dto->name = $department->getName();
        $dto->locationId = $department->getLocation()->getId();
        $dto->locationName = $department->getLocation()->getName();

        return $dto;
    }
}
