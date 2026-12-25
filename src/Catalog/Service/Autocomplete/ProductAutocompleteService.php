<?php

declare(strict_types=1);

namespace App\Catalog\Service\Autocomplete;

use App\Catalog\Repository\ProductRepository;
use App\Common\Autocomplete\Dto\AutocompleteQueryDto;

//TODO перенести AutocompleteService в абстрактный с обязательный реализацией или в интерфейс
final readonly class ProductAutocompleteService
{
    public function __construct(
        private ProductRepository $repository,
    ) {
    }

    /** @return list<array{value: string, text: string}> */
    public function search(AutocompleteQueryDto $criteria, bool $includeInactive): array
    {
        if (!$criteria->isValid()) {
            return [];
        }

        $rows = $this->repository->findForAutocomplete($criteria, $includeInactive);

        return array_map($this->formatChoice(...), $rows);
    }

    public function getChoiceLabel(int $id, bool $includeInactive): ?string
    {
        $row = $this->repository->findForAutocompleteById($id, $includeInactive);

        return $row === null ? null : $this->formatChoice($row)['text'];
    }

    /** @return array{value: string, text: string} */
    private function formatChoice(array $row): array
    {
        return [
            'value' => (string) $row['id'],
            'text' => $row['name'] . ' · ' . ($row['article'] ?? '№ ' . $row['id']) . ' · ' . $row['unit']->getTitle(),
        ];
    }
}
