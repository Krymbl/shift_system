<?php

declare(strict_types=1);

namespace App\Organization\Service\Autocomplete;

use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\Organization\Repository\LocationRepository;

final readonly class LocationAutocompleteService
{
    public function __construct(
        private LocationRepository $repository,
    ) {
    }

    /** @return list<array{value: string, text: string}> */
    public function search(AutocompleteQueryDto $criteria, ?array $locationIds, bool $includeInactive): array
    {
        if (!$criteria->isValid()) {
            return [];
        }

        $rows = $this->repository->findForAutocomplete($criteria, $locationIds, $includeInactive);

        return array_map($this->formatChoice(...), $rows);
    }

    public function getChoiceLabel(int $id, ?array $locationIds, bool $includeInactive): ?string
    {
        $row = $this->repository->findForAutocompleteById($id, $locationIds, $includeInactive);

        return $row === null ? null : $this->formatChoice($row)['text'];
    }

    /** @return array{value: string, text: string} */
    private function formatChoice(array $row): array
    {
        $label = $row['name'] . ($row['address'] ? ' · ' . $row['address'] : '');
        if ($row['closedAt'] !== null) {
            $label .= ' (закрыта)';
        }

        return [
            'value' => (string) $row['id'],
            'text' => $label,
        ];
    }
}
