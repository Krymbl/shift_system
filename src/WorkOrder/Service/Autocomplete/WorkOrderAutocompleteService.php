<?php

declare(strict_types=1);

namespace App\WorkOrder\Service\Autocomplete;

use App\Common\Autocomplete\AutocompleteFormatter;
use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\WorkOrder\Repository\WorkOrderRepository;

final readonly class WorkOrderAutocompleteService
{
    public function __construct(
        private WorkOrderRepository $repository,
    ) {
    }

    /** @return list<array{value: string, text: string}> */
    public function search(AutocompleteQueryDto $criteria, ?array $locationIds): array
    {
        if (!$criteria->isValid()) {
            return [];
        }

        $rows = $this->repository->findForAutocomplete($criteria, $locationIds);

        return array_map($this->formatChoice(...), $rows);
    }

    public function getChoiceLabel(int $id, ?array $locationIds): ?string
    {
        $row = $this->repository->findForAutocompleteById($id, $locationIds);

        return $row === null ? null : $this->formatChoice($row)['text'];
    }

    /** @return array{value: string, text: string} */
    private function formatChoice(array $row): array
    {
        $name = AutocompleteFormatter::fullUserName($row);

        return [
            'value' => (string) $row['id'],
            'text' => rtrim('№ ' . $row['id'] . ' · ' . $row['locationName'] . ' ' . $name),
        ];
    }
}
