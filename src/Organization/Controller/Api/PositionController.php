<?php

declare(strict_types=1);

namespace App\Organization\Controller\Api;

use App\Common\Autocomplete\Http\AutocompleteHttpHelper;
use App\Organization\Service\Autocomplete\PositionAutocompleteService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/api/position', name: 'api_position_', format: 'json')]
final readonly class PositionController
{
    public function __construct(
        private AutocompleteHttpHelper $autocompleteHttpHelper,
        private PositionAutocompleteService $autocompleteService,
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
