<?php

declare(strict_types=1);

namespace App\Organization\Dto;

use App\Organization\Entity\Department;
use App\Organization\Entity\Employee;
use App\Organization\Entity\EmployeeAssignment;
use App\Organization\Entity\Position;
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
    public ?Employee $employee = null;

    #[Assert\NotBlank(message: 'Должность обязательна', groups: ['create'])]
    public ?Position $position = null;

    #[Assert\NotBlank(message: 'Отдел обязателен', groups: ['create'])]
    public ?Department $department = null;

    public static function fromEmployeeAssignment(EmployeeAssignment $employeeAssignment): self
    {
        $dto = new self();
        $dto->hourlyRate = $employeeAssignment->getHourlyRate();
        $dto->employee = $employeeAssignment->getEmployee();
        $dto->position = $employeeAssignment->getPosition();
        $dto->department = $employeeAssignment->getDepartment();

        return $dto;
    }
}
