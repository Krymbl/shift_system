<?php

declare(strict_types=1);

namespace App\Shift\Exception;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class ShiftNotFoundException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_NOT_FOUND;

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Смена не найдена', $previous);
    }
}
