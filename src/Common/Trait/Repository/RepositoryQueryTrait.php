<?php

declare(strict_types=1);

namespace App\Common\Trait\Repository;

use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\ORM\Query\Expr\Andx;
use Doctrine\ORM\QueryBuilder;

trait RepositoryQueryTrait
{
    /** @return list<array<string, mixed>> */
    private function autocompleteResults(QueryBuilder $query, AutocompleteQueryDto $criteria): array
    {
        return $query->setFirstResult($criteria->offset)
            ->setMaxResults($criteria->limit)
            ->getQuery()
            ->getArrayResult();
    }

    /**
     * @param int[] $ids
     * @return array<int, object>
     */
    public function findByIdsForRead(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $query = $this->createQueryBuilder('item', 'item.id')
            ->where('item.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->orderBy('item.id')
            ->getQuery();
        $this->applyLock($query, LockMode::PESSIMISTIC_READ);

        return $query->getResult();
    }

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
     * @param array<string, string> $allowedFields
     * @param array<string, string> $fieldAliases
     */
    private function applySort(
        QueryBuilder $query,
        array $sort,
        array $allowedFields,
        array $fieldAliases = [],
    ): void {
        if ($sort === []) {
            return;
        }

        $query->resetDQLPart('orderBy');
        $alias = $query->getRootAliases()[0];

        foreach ($sort as $field => $direction) {
            if (
                !isset($allowedFields[$field])
                || !in_array($direction, ['ASC', 'DESC'], true)
            ) {
                continue;
            }

            $fieldAlias = $fieldAliases[$field] ?? $alias;
            $query->addOrderBy($fieldAlias . '.' . $field, $direction);
        }

        $query->addOrderBy($alias . '.id', 'ASC');
    }

    /** @param list<string> $fields */
    private function applySearch(
        QueryBuilder $query,
        ?string $search,
        array $fields,
        bool $searchById = false,
    ): void {
        if ($search === null || $search === '') {
            return;
        }

        $condition = $this->textSearch($query, $search, $fields);
        if ($searchById && ctype_digit($search)) {
            $alias = $query->getRootAliases()[0];
            $condition = $query->expr()->orX($alias . '.id = :searchId', $condition);
            $query->setParameter('searchId', (int) $search);
        }

        $query->andWhere($condition);
    }

    /** @param list<string> $fields */
    private function textSearch(QueryBuilder $query, string $search, array $fields): Andx
    {
        $words = $query->expr()->andX();
        foreach (preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) as $index => $word) {
            $parameter = 'word' . $index;
            $conditions = $query->expr()->orX();
            foreach ($fields as $field) {
                $conditions->add("LOWER($field) LIKE :$parameter ESCAPE '!'");
            }

            $words->add($conditions);
            $query->setParameter($parameter, '%' . $this->escapeLike(mb_strtolower($word)) . '%');
        }

        return $words;
    }
}
