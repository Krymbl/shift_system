<?php

declare(strict_types=1);

namespace App\Identity\Exception;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class FirstLoginCodeUnavailableException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_CONFLICT;

    public function __construct()
    {
        parent::__construct('Код можно выдать только действующей учётной записи, ожидающей первого входа');
    }
}
