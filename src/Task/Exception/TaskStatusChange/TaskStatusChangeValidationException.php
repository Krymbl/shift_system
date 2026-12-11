<?php

declare(strict_types=1);

namespace App\Task\Exception\TaskStatusChange;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class TaskStatusChangeValidationException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_UNPROCESSABLE_ENTITY;
}
