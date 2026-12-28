<?php

declare(strict_types=1);

namespace App\WorkOrder\Controller\Api;

use App\Common\Autocomplete\Http\AutocompleteHttpHelper;
use App\WorkOrder\Service\Autocomplete\WorkObjectAutocompleteService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/api/work-object', name: 'api_work-object_', format: 'json')]
final readonly class WorkObjectController
{
    public function __construct(
        private AutocompleteHttpHelper $autocompleteHttpHelper,
        private WorkObjectAutocompleteService $autocompleteService,
    ) {
    }

    #[Route(path: '/autocomplete', name: 'autocomplete', methods: ['GET'])]
    public function autocomplete(Request $request): JsonResponse
    {
        $results = $this->autocompleteService->search(
            $this->autocompleteHttpHelper->query($request),
            $request->query->getBoolean('includeInactive'),
        );

        return $this->autocompleteHttpHelper->response($request, $results);
    }
}
