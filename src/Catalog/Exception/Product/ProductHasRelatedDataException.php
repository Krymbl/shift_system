<?php

declare(strict_types=1);

namespace App\Catalog\Exception\Product;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class ProductHasRelatedDataException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_CONFLICT;

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Невозможно удалить товар, пока с ним связаны другие данные', $previous);
    }
}
