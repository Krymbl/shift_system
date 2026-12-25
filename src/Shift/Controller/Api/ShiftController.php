<?php

declare(strict_types=1);

namespace App\Shift\Controller\Api;

use App\Common\Autocomplete\Http\AutocompleteHttpHelper;
use App\Identity\Entity\User;
use App\Organization\Service\EmployeeAssignmentService;
use App\Shift\Service\Autocomplete\ShiftAutocompleteService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route(path: '/api/shift', name: 'api_shift_', format: 'json')]
final readonly class ShiftController
{
    public function __construct(
        private EmployeeAssignmentService $assignments,
        private AutocompleteHttpHelper $autocompleteHttpHelper,
        private ShiftAutocompleteService $autocompleteService,
    ) {
    }

    #[Route(path: '/autocomplete', name: 'autocomplete', methods: ['GET'])]
    public function autocomplete(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $locationId = $request->query->getInt('locationId');
        if ($locationId <= 0) {
            return $this->autocompleteHttpHelper->response($request, []);
        }

        $locationIds = $this->assignments->getAccessibleLocationIds($user);
        if ($locationIds !== null && !in_array($locationId, $locationIds, true)) {
            return $this->autocompleteHttpHelper->response($request, []);
        }

        $results = $this->autocompleteService->search(
            $this->autocompleteHttpHelper->query($request),
            $locationId,
        );

        return $this->autocompleteHttpHelper->response($request, $results);
    }
}
