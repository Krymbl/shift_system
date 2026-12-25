<?php

declare(strict_types=1);

namespace App\Organization\Dto;

use App\Organization\Entity\EmployeeAssignment;
use Symfony\Component\Validator\Constraints as Assert;

final class EmployeeAssignmentSaveDto
{
    #[Assert\NotBlank(message: 'Ставка обязательна')]
    #[Assert\GreaterThanOrEqual(value: 0, message: 'Ставка не должна быть отрицательной')]
    #[Assert\LessThanOrEqual(
        value: 100000000,
        message: 'Ставка не должна превышать 1 000 000 рублей в час',
    )]
    public ?int $hourlyRate = null;

    #[Assert\NotBlank(message: 'Сотрудник обязателен', groups: ['create'])]
    public ?int $employeeId = null;
    public ?string $employeeName = null;

    #[Assert\NotBlank(message: 'Должность обязательна', groups: ['create'])]
    public ?int $positionId = null;
    public ?string $positionName = null;

    #[Assert\NotBlank(message: 'Отдел обязателен', groups: ['create'])]
    public ?int $departmentId = null;
    public ?string $departmentName = null;
    public ?string $locationName = null;

    public static function fromEmployeeAssignment(EmployeeAssignment $employeeAssignment): self
    {
        $dto = new self();
        $dto->hourlyRate = $employeeAssignment->getHourlyRate();
        $dto->employeeId = $employeeAssignment->getEmployee()->getId();
        $dto->employeeName = $employeeAssignment->getEmployee()->getUser()->getFullName();
        $dto->positionId = $employeeAssignment->getPosition()->getId();
        $dto->positionName = $employeeAssignment->getPosition()->getName();
        $dto->departmentId = $employeeAssignment->getDepartment()->getId();
        $dto->departmentName = $employeeAssignment->getDepartment()->getName();
        $dto->locationName = $employeeAssignment->getDepartment()->getLocation()->getName();

        return $dto;
    }
}
