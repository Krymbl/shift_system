<?php

declare(strict_types=1);

namespace App\Task\Service\Autocomplete;

use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\Task\Repository\TaskRepository;

final readonly class TaskAutocompleteService
{
    public function __construct(
        private TaskRepository $repository,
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
        return [
            'value' => (string) $row['id'],
            'text' => '№ ' . $row['id'] . ' · ' . $row['name'],
        ];
    }
}
