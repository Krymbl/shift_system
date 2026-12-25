<?php

declare(strict_types=1);

namespace App\Task\Controller\Api;

use App\Common\Autocomplete\Http\AutocompleteHttpHelper;
use App\Identity\Entity\User;
use App\Organization\Service\EmployeeAssignmentService;
use App\Task\Service\Autocomplete\TaskAutocompleteService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route(path: '/api/task', name: 'api_task_', format: 'json')]
final readonly class TaskController
{
    public function __construct(
        private EmployeeAssignmentService $assignments,
        private AutocompleteHttpHelper $autocompleteHttpHelper,
        private TaskAutocompleteService $autocompleteService,
    ) {
    }

    #[Route(path: '/autocomplete', name: 'autocomplete', methods: ['GET'])]
    public function autocomplete(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $locationIds = $this->assignments->getAccessibleLocationIds($user);

        $results = $this->autocompleteService->search(
            $this->autocompleteHttpHelper->query($request),
            $locationIds,
        );

        return $this->autocompleteHttpHelper->response($request, $results);
    }
}
