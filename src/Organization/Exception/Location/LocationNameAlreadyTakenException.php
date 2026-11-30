<?php

declare(strict_types=1);

namespace App\Organization\Exception\Location;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class LocationNameAlreadyTakenException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_CONFLICT;

    public function __construct(
        ?\Throwable $previous = null
    )
    {
        parent::__construct('Точка с таким названием уже существует', $previous);
    }
}
