<?php

declare(strict_types=1);

namespace App\Payroll\Exception\LedgerEntry;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class LedgerEntryInvalidException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_UNPROCESSABLE_ENTITY;
}
