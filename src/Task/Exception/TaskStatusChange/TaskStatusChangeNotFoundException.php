<?php

declare(strict_types=1);

namespace App\Task\Exception\TaskStatusChange;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class TaskStatusChangeNotFoundException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_NOT_FOUND;

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Запись истории задачи не найдена', $previous);
    }
}
