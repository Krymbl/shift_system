<?php

declare(strict_types=1);

namespace App\Catalog\Exception\ServiceChecklistItem;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class ServiceChecklistItemHasRelatedDataException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_CONFLICT;

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Удалению препятствуют связанные данные', $previous);
    }
}
