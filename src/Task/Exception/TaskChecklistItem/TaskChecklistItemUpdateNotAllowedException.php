<?php

declare(strict_types=1);

namespace App\Task\Exception\TaskChecklistItem;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class TaskChecklistItemUpdateNotAllowedException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_CONFLICT;
}
