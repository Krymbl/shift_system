<?php

declare(strict_types=1);

namespace App\Payroll\Exception\LedgerEntry;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class LedgerEntryShiftAlreadyRecordedException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_CONFLICT;

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Начисление за смену уже существует', $previous);
    }
}
