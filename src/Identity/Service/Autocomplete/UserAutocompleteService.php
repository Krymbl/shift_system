<?php

declare(strict_types=1);

namespace App\Identity\Service\Autocomplete;

use App\Common\Autocomplete\AutocompleteFormatter;
use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\Identity\Repository\UserRepository;

final readonly class UserAutocompleteService
{
    public function __construct(
        private UserRepository $repository,
    ) {
    }

    /** @return list<array{value: string, text: string}> */
    public function search(AutocompleteQueryDto $criteria): array
    {
        if (!$criteria->isValid(AutocompleteQueryDto::NAME_MIN_LENGTH)) {
            return [];
        }

        $rows = $this->repository->findForAutocomplete($criteria);

        return array_map($this->formatChoice(...), $rows);
    }

    public function getChoiceLabel(int $id): ?string
    {
        $row = $this->repository->findForAutocompleteById($id);

        return $row === null ? null : $this->formatChoice($row)['text'];
    }

    /**
     * @param array{id: int, lastName: string, firstName: string, patronymic: ?string, email: string} $row
     * @return array{value: string, text: string}
     */
    private function formatChoice(array $row): array
    {
        $name = AutocompleteFormatter::fullUserName($row);

        return [
            'value' => (string) $row['id'],
            'text' => sprintf('%s (%s)', $name, $row['email']),
        ];
    }
}
