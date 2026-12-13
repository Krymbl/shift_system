<?php

declare(strict_types=1);

namespace App\Payroll\Exception\LedgerEntry;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class LedgerEntryNotFoundException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_NOT_FOUND;

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Проводка не найдена', $previous);
    }
}
