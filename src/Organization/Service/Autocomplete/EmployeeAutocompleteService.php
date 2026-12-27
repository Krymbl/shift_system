<?php

declare(strict_types=1);

namespace App\Organization\Service\Autocomplete;

use App\Common\Autocomplete\AutocompleteFormatter;
use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\Identity\Entity\User;
use App\Organization\Enum\Autocomplete\EmployeeSearchScope;
use App\Organization\Repository\EmployeeRepository;

final readonly class EmployeeAutocompleteService
{
    public function __construct(
        private EmployeeRepository $repository,
    ) {
    }

    /** @return list<array{value: string, text: string}> */
    public function search(
        AutocompleteQueryDto $criteria,
        ?array $locationIds,
        EmployeeSearchScope $scope,
        ?User $actor = null,
    ): array {
        if (!$criteria->isValid(AutocompleteQueryDto::NAME_MIN_LENGTH)) {
            return [];
        }

        $rows = $this->repository->findForAutocomplete($criteria, $locationIds, $scope, $this->getExcludedUser($actor));

        return array_map($this->formatChoice(...), $rows);
    }

    public function getChoiceLabel(int $id, ?array $locationIds, EmployeeSearchScope $scope, ?User $actor = null): ?string
    {
        $row = $this->repository->findForAutocompleteById($id, $locationIds, $scope, $this->getExcludedUser($actor));

        return $row === null ? null : $this->formatChoice($row)['text'];
    }

    private function getExcludedUser(?User $actor): ?User
    {
        return $actor?->isSuperAdmin() ? null : $actor;
    }

    /** @return array{value: string, text: string} */
    private function formatChoice(array $row): array
    {
        $name = AutocompleteFormatter::fullUserName($row);

        return [
            'value' => (string) $row['id'],
            'text' => $name . ' · № ' . $row['id'],
        ];
    }
}
