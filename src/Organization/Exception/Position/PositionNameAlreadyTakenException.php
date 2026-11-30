<?php

declare(strict_types=1);

namespace App\Organization\Exception\Position;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class PositionNameAlreadyTakenException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_CONFLICT;

    public function __construct(
        ?\Throwable $previous = null
    )
    {
        parent::__construct('Должность с таким названием уже существует', $previous);
    }
}
