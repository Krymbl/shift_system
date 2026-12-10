<?php

declare(strict_types=1);

namespace App\Task\Exception\Task;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class TaskHasRelatedDataException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_CONFLICT;

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Удалению задачи препятствуют связанные данные', $previous);
    }
}
