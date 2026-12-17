<?php

declare(strict_types=1);

namespace App\Common\Util;

use App\Common\Exception\AbstractBusinessException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

final class UniqueViolationMapper
{
    /**
     * @template T of AbstractBusinessException
     * @param array<string, class-string<T>> $exceptions
     * @return T
     * @throws UniqueConstraintViolationException
     */
    public static function map(UniqueConstraintViolationException $e, array $exceptions): AbstractBusinessException
    {
        foreach ($exceptions as $indexName => $exceptionClass) {
            if (stripos($e->getMessage(), $indexName) !== false) {
                return new $exceptionClass($e);
            }
        }

        throw $e;
    }
}
