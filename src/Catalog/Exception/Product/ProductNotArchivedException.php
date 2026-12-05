<?php

declare(strict_types=1);

namespace App\Catalog\Exception\Product;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class ProductNotArchivedException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_CONFLICT;

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Товар не находится в архиве', $previous);
    }
}
