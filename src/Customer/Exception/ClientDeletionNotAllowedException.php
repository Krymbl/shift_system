<?php

declare(strict_types=1);

namespace App\Customer\Exception;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class ClientDeletionNotAllowedException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_FORBIDDEN;

    public function __construct()
    {
        parent::__construct('Удалить профиль можно только до первого входа пользователя');
    }
}
