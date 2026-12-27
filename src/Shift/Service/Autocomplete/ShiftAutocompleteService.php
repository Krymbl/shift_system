<?php

declare(strict_types=1);

namespace App\Shift\Service\Autocomplete;

use App\Common\Autocomplete\AutocompleteFormatter;
use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\Shift\Repository\ShiftRepository;

final readonly class ShiftAutocompleteService
{
    public function __construct(
        private ShiftRepository $repository,
    ) {
    }

    /** @return list<array{value: string, text: string}> */
    public function search(AutocompleteQueryDto $criteria, int $locationId): array
    {
        if (!$criteria->isValid()) {
            return [];
        }

        $rows = $this->repository->findForAutocomplete($criteria, $locationId);

        return array_map($this->formatChoice(...), $rows);
    }

    public function getChoiceLabel(int $id, int $locationId): ?string
    {
        $row = $this->repository->findForAutocompleteById($id, $locationId);

        return $row === null ? null : $this->formatChoice($row)['text'];
    }

    /** @return array{value: string, text: string} */
    private function formatChoice(array $row): array
    {
        $name = AutocompleteFormatter::fullUserName($row);

        return [
            'value' => (string) $row['id'],
            'text' => '№ ' . $row['id'] . ' · ' . $name . ' · ' . $row['positionName'],
        ];
    }
}
