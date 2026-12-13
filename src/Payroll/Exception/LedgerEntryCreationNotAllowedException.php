<?php

declare(strict_types=1);

namespace App\Payroll\Exception\LedgerEntry;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class LedgerEntryCreationNotAllowedException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_FORBIDDEN;

    public function __construct(string $message = 'Невозможно создать такую запись', ?\Throwable $previous = null)
    {
        parent::__construct($message, $previous);
    }
}
