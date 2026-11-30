<?php

declare(strict_types=1);

namespace App\Organization\Exception\Location;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class LocationNotFoundException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_NOT_FOUND;

    public function __construct(
        ?\Throwable $previous = null
    ) {
        parent::__construct('Точка не найдена', $previous);
    }
}
