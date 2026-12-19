<?php

declare(strict_types=1);

namespace App\Payroll\Exception;

final class LedgerEntryOperationAlreadyRecordedException extends LedgerEntryInvalidException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Эта операция уже зарегистрирована', $previous);
    }
}
