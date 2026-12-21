<?php

declare(strict_types=1);

namespace App\Identity\Service;

use App\Identity\Dto\UserFilterDto;
use App\Identity\Repository\UserRepository;

final readonly class UserAutocompleteService
{
    public function __construct(
        private UserRepository $repository,
    ) {
    }

    /** @return list<array{value: string, text: string}> */
    public function getForAutocomplete(string $search): array
    {
        $search = trim($search);
        if (mb_strlen($search) < 2 || mb_strlen($search) > UserFilterDto::SEARCH_MAX_LENGTH) {
            return [];
        }

        $filters = new UserFilterDto();
        $filters->search = $search;

        return array_map($this->formatChoice(...), $this->repository->findForAutocomplete($filters));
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
        $name = trim($row['lastName'] . ' ' . $row['firstName'] . ' ' . $row['patronymic']);

        return [
            'value' => (string) $row['id'],
            'text' => sprintf('%s (%s)', $name, $row['email']),
        ];
    }
}
