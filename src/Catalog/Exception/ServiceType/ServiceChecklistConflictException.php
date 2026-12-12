<?php

declare(strict_types=1);

namespace App\Catalog\Exception\ServiceType;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class ServiceChecklistConflictException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_CONFLICT;

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Состав чек-листа изменился или передан неверный пункт. Откройте форму заново.', $previous);
    }
}
