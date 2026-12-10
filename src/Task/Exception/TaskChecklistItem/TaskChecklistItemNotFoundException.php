<?php

declare(strict_types=1);

namespace App\Task\Exception\TaskChecklistItem;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class TaskChecklistItemNotFoundException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_NOT_FOUND;

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Пункт чек-листа задачи не найден', $previous);
    }
}
