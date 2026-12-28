<?php

declare(strict_types=1);

namespace App\WorkOrder\Service\Autocomplete;

use App\Common\Autocomplete\AutocompleteFormatter;
use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\WorkOrder\Repository\WorkObjectRepository;

final readonly class WorkObjectAutocompleteService
{
    public function __construct(
        private WorkObjectRepository $repository,
    ) {
    }

    /** @return list<array{value: string, text: string, clientId: string, clientName: string}> */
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

    /** @return array{value: string, text: string, clientId: string, clientName: string} */
    private function formatChoice(array $row): array
    {
        $name = AutocompleteFormatter::fullUserName($row);

        return [
            'value' => (string) $row['id'],
            'clientId' => (string) $row['clientId'],
            'clientName' => $name . ' · № ' . $row['clientId'],
            'text' => ($row['identifier'] ?? '№ ' . $row['id']) . ' · ' . $name,
        ];
    }
}
