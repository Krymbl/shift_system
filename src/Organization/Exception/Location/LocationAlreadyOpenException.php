<?php

declare(strict_types=1);

namespace App\Organization\Exception\Location;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class LocationAlreadyOpenException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_CONFLICT;

    public function __construct(
        ?\Throwable $previous = null
    ) {
        parent::__construct('Точка уже открыта', $previous);
    }
}
