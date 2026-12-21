<?php

declare(strict_types=1);

namespace App\WorkOrder\Exception\WorkObject;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class WorkObjectIdentifierAlreadyTakenException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_CONFLICT;

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Этот номер уже занят действующим объектом', $previous);
    }
}
