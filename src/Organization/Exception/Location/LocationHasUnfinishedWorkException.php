<?php

declare(strict_types=1);

namespace App\Organization\Exception\Location;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class LocationHasUnfinishedWorkException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_CONFLICT;
}
