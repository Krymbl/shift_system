<?php

declare(strict_types=1);

namespace App\Common\Doctrine\Repository;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;

final class QueryLock
{
    public static function apply(Query $query, ?LockMode $lockMode): void
    {
        if ($lockMode !== null) {
            $query->setLockMode($lockMode)
                ->setHint(Query::HINT_REFRESH, true);
        }
    }
}
