<?php

declare(strict_types=1);

namespace App\Organization\Exception\Employee;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class EmployeeReinstatementNotAllowedException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_CONFLICT;

    public function __construct(
        string $message,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $previous);
    }
}
