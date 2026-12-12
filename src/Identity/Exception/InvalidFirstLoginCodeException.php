<?php

declare(strict_types=1);

namespace App\Identity\Exception;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class InvalidFirstLoginCodeException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_BAD_REQUEST;

    public function __construct()
    {
        parent::__construct('Проверьте почту и код первого входа. Возможно, срок действия кода истёк.');
    }
}
