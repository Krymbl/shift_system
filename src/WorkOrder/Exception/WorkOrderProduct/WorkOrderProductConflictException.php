<?php

declare(strict_types=1);

namespace App\WorkOrder\Exception\WorkOrderProduct;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class WorkOrderProductConflictException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_CONFLICT;

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Товар уже добавлен в заказ. Обновите страницу и проверьте количество', $previous);
    }
}
