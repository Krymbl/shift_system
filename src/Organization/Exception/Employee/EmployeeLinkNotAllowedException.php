<?php

declare(strict_types=1);

namespace App\Organization\Exception\Employee;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class EmployeeLinkNotAllowedException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_FORBIDDEN;

    public function __construct()
    {
        parent::__construct('К этой учётной записи нельзя привязать профиль сотрудника');
    }
}
