<?php

declare(strict_types=1);

namespace App\Identity\Exception;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class AccountDeactivatedException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_FORBIDDEN;

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Учётная запись деактивирована', $previous);
    }

}
