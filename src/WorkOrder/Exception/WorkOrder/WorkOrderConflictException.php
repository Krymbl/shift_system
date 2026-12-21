<?php

declare(strict_types=1);

namespace App\WorkOrder\Exception\WorkOrder;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class WorkOrderConflictException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_CONFLICT;
}
