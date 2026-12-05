<?php

declare(strict_types=1);

namespace App\Catalog\Exception\ServiceType;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class ServiceTypeNameAlreadyTakenException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_CONFLICT;

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Услуга с таким названием уже существует', $previous);
    }
}
