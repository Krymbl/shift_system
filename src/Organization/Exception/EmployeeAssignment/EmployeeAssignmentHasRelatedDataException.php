<?php

declare(strict_types=1);

namespace App\Organization\Exception\EmployeeAssignment;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class EmployeeAssignmentHasRelatedDataException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_CONFLICT;

    public function __construct(
        ?\Throwable $previous = null
    ) {
        parent::__construct('Назначение сотрудника имеет связанные данные', $previous);
    }
}
