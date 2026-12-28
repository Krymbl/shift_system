<?php

declare(strict_types=1);

namespace App\WorkOrder\Controller\Api;

use App\Common\Autocomplete\Http\AutocompleteHttpHelper;
use App\Identity\Entity\User;
use App\Organization\Service\EmployeeAssignmentService;
use App\WorkOrder\Service\Autocomplete\WorkOrderAutocompleteService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route(path: '/api/work-order', name: 'api_work-order_', format: 'json')]
final readonly class WorkOrderController
{
    public function __construct(
        private EmployeeAssignmentService $assignments,
        private AutocompleteHttpHelper $autocompleteHttpHelper,
        private WorkOrderAutocompleteService $autocompleteService,
    ) {
    }

    #[Route(path: '/autocomplete', name: 'autocomplete', methods: ['GET'])]
    public function autocomplete(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $locationId = $request->query->getInt('locationId');
        $locationIds = $this->assignments->getAccessibleLocationIds($user, $locationId > 0 ? $locationId : null);

        $results = $this->autocompleteService->search(
            $this->autocompleteHttpHelper->query($request),
            $locationIds,
        );

        return $this->autocompleteHttpHelper->response($request, $results);
    }
}
