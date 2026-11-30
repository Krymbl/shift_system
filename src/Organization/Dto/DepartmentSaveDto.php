<?php

declare(strict_types=1);

namespace App\Organization\Dto;

use App\Organization\Entity\Department;
use App\Organization\Entity\Location;
use Symfony\Component\Validator\Constraints as Assert;

//todo обрабатывать уникальность имени
final class DepartmentSaveDto
{
    #[Assert\NotBlank(message: 'Название обязательно')]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Название должно содержать не больше {{ limit }} символов',
    )]
    public ?string $name = null;

    #[Assert\NotBlank(message: 'Точка обязательна', groups: ['create'])]
    public ?Location $location = null;

    public static function fromDepartment(Department $department): self
    {
        $dto = new self();
        $dto->name = $department->getName();
        $dto->location = $department->getLocation();

        return $dto;
    }
}
