<?php

declare(strict_types=1);

namespace App\Common\Trait\Repository;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;

trait RepositoryQueryTrait
{
    private function applyLock(Query $query, ?LockMode $lockMode): void
    {
        if ($lockMode !== null) {
            $query->setLockMode($lockMode)
                ->setHint(Query::HINT_REFRESH, true);
        }
    }

    private function escapeLike(string $value): string
    {
        return strtr($value, [
            '!' => '!!',
            '%' => '!%',
            '_' => '!_',
        ]);
    }

    /**
     * @param array<string, 'ASC'|'DESC'> $sort
     * @param list<string> $allowedFields
     */
    private function applySort(QueryBuilder $query, array $sort, array $allowedFields): void
    {
        $alias = $query->getRootAliases()[0];

        foreach ($sort as $field => $direction) {
            if (
                !in_array($field, $allowedFields, true)
                || !in_array($direction, ['ASC', 'DESC'], true)
            ) {
                continue;
            }

            $query->addOrderBy($alias . '.' . $field, $direction);
        }

        $query->addOrderBy($alias . '.id', 'ASC');
    }
}
