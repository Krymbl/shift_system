<?php

declare(strict_types=1);

namespace App\Catalog\Service\Autocomplete;

use App\Catalog\Repository\ProductRepository;
use App\Common\Autocomplete\Dto\AutocompleteQueryDto;

final readonly class ProductAutocompleteService
{
    public function __construct(
        private ProductRepository $repository,
    ) {
    }

    /** @return list<array{value: string, text: string, price: int, unit: string}> */
    public function search(AutocompleteQueryDto $criteria, bool $includeInactive): array
    {
        if (!$criteria->isValid()) {
            return [];
        }

        $rows = $this->repository->findForAutocomplete($criteria, $includeInactive);

        return array_map($this->formatChoice(...), $rows);
    }

    /** @return array{value: string, text: string, price: int, unit: string}|null */
    public function getChoice(int $id, bool $includeInactive): ?array
    {
        $row = $this->repository->findForAutocompleteById($id, $includeInactive);

        return $row === null ? null : $this->formatChoice($row);
    }

    /** @return array{value: string, text: string, price: int, unit: string} */
    private function formatChoice(array $row): array
    {
        return [
            'value' => (string) $row['id'],
            'price' => $row['price'],
            'unit' => $row['unit']->getTitle(),
            'text' => $row['name'] . ' · ' . ($row['article'] ?? '№ ' . $row['id']) . ' · ' . $row['unit']->getTitle(),
        ];
    }
}
