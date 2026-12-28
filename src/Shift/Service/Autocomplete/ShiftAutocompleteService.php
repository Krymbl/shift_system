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

    /** @return list<array{value: string, text: string, positionId: int, positionName: string}> */
    public function search(AutocompleteQueryDto $criteria, int $locationId): array
    {
        if (!$criteria->isValid()) {
            return [];
        }

        $rows = $this->repository->findForAutocomplete($criteria, $locationId);

        return array_map($this->formatChoice(...), $rows);
    }

    /** @return array{value: string, text: string, positionId: int, positionName: string}|null */
    public function getChoice(int $id, int $locationId): ?array
    {
        $row = $this->repository->findForAutocompleteById($id, $locationId);

        return $row === null ? null : $this->formatChoice($row);
    }

    /** @return array{value: string, text: string, positionId: int, positionName: string} */
    private function formatChoice(array $row): array
    {
        $name = AutocompleteFormatter::fullUserName($row);

        return [
            'value' => (string) $row['id'],
            'positionId' => (int) $row['positionId'],
            'positionName' => $row['positionName'],
            'text' => '№ ' . $row['id'] . ' · ' . $name . ' · ' . $row['positionName'],
        ];
    }
}
