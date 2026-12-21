<?php

declare(strict_types=1);

namespace App\Common\Trait\Repository;

use Doctrine\ORM\QueryBuilder;

trait SortingTrait
{
    /** @param array<string, 'ASC'|'DESC'> $sort */
    private function applySort(QueryBuilder $query, array $sort): void
    {
        foreach ($sort as $field => $direction) {
            if (!isset(self::SORT_FIELDS[$field]) || !in_array($direction, ['ASC', 'DESC'], true)) {
                continue;
            }

            $query->addOrderBy(self::SORT_FIELDS[$field], $direction);
        }

        $query->addOrderBy($query->getRootAliases()[0] . '.id', 'ASC');
    }
}
