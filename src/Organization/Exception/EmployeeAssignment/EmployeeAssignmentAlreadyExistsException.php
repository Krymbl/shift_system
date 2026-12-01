<?php

declare(strict_types=1);

namespace App\Organization\Exception\EmployeeAssignment;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class EmployeeAssignmentAlreadyExistsException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_CONFLICT;

    public function __construct(
        ?\Throwable $previous = null
    )
    {
        parent::__construct('Назначение этого сотрудника в этом отделе на эту должность уже существует', $previous);
    }
}
