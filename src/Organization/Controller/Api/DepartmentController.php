<?php

declare(strict_types=1);

namespace App\Organization\Controller\Api;

use App\Common\Autocomplete\Http\AutocompleteHttpHelper;
use App\Identity\Entity\User;
use App\Organization\Service\Autocomplete\DepartmentAutocompleteService;
use App\Organization\Service\EmployeeAssignmentService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route(path: '/api/department', name: 'api_department_', format: 'json')]
final readonly class DepartmentController
{
    public function __construct(
        private EmployeeAssignmentService $assignments,
        private AutocompleteHttpHelper $autocompleteHttpHelper,
        private DepartmentAutocompleteService $autocompleteService,
    ) {
    }

    #[Route(path: '/autocomplete', name: 'autocomplete', methods: ['GET'])]
    public function autocomplete(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $locationIds = $this->assignments->getAccessibleLocationIds($user);

        $results = $this->autocompleteService->search(
            $this->autocompleteHttpHelper->query($request),
            $locationIds,
            $request->query->getBoolean('includeInactive'),
        );

        return $this->autocompleteHttpHelper->response($request, $results);
    }
}
