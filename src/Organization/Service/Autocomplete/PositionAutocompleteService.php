<?php

declare(strict_types=1);

namespace App\Organization\Service\Autocomplete;

use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\Organization\Repository\PositionRepository;

final readonly class PositionAutocompleteService
{
    public function __construct(
        private PositionRepository $repository,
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
        $label = $row['name'];
        if ($row['archivedAt'] !== null) {
            $label .= ' (в архиве)';
        }

        return [
            'value' => (string) $row['id'],
            'text' => $label,
        ];
    }
}
