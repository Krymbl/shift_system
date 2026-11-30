<?php

declare(strict_types=1);

namespace App\Organization\Exception\Department;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class DepartmentHasRelatedDataException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_CONFLICT;

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Невозможно удалить отдел, пока с ним связаны другие данные', $previous);
    }
}
