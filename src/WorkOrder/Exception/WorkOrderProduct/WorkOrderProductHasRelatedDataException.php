<?php

declare(strict_types=1);

namespace App\WorkOrder\Exception\WorkOrderProduct;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class WorkOrderProductHasRelatedDataException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_CONFLICT;

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Удалению препятствуют связанные данные', $previous);
    }
}
