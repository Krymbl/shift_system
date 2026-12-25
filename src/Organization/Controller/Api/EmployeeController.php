<?php

declare(strict_types=1);

namespace App\Organization\Controller\Api;

use App\Common\Autocomplete\Http\AutocompleteHttpHelper;
use App\Identity\Entity\User;
use App\Organization\Enum\Autocomplete\EmployeeSearchScope;
use App\Organization\Service\Autocomplete\EmployeeAutocompleteService;
use App\Organization\Service\EmployeeAssignmentService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route(path: '/api/employee', name: 'api_employee_', format: 'json')]
final readonly class EmployeeController
{
    public function __construct(
        private EmployeeAssignmentService $assignments,
        private AutocompleteHttpHelper $autocompleteHttpHelper,
        private EmployeeAutocompleteService $autocompleteService,
    ) {
    }

    #[Route(path: '/autocomplete', name: 'autocomplete', methods: ['GET'])]
    public function autocomplete(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $scope = $request->query->getEnum('scope', EmployeeSearchScope::class, EmployeeSearchScope::ACTIVE);
        $locationIds = match ($scope) {
            EmployeeSearchScope::ALL, EmployeeSearchScope::ACTIVE => null,
            default => $this->assignments->getAccessibleLocationIds($user),
        };
        $actor = match ($scope) {
            EmployeeSearchScope::ACTIVE, EmployeeSearchScope::PAYROLL => $user,
            default => null,
        };

        $results = $this->autocompleteService->search(
            $this->autocompleteHttpHelper->query($request),
            $locationIds,
            $scope,
            $actor,
        );

        return $this->autocompleteHttpHelper->response($request, $results);
    }
}
