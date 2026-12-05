<?php

declare(strict_types=1);

namespace App\Catalog\Exception\ServiceChecklistItem;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class ServiceChecklistItemNotFoundException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_NOT_FOUND;

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Пункт чек-листа услуги не найден', $previous);
    }
}
