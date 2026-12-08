<?php

declare(strict_types=1);

namespace App\Catalog\Exception\Product;

use App\Common\Exception\AbstractBusinessException;
use Symfony\Component\HttpFoundation\Response;

final class ProductUnitChangeNotAllowedException extends AbstractBusinessException
{
    protected const int STATUS_CODE = Response::HTTP_CONFLICT;

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Нельзя изменить единицу измерения товара, использованного в заказ-наряде', $previous);
    }
}
