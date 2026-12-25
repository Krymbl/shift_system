<?php

declare(strict_types=1);

namespace App\Customer\Controller\Api;

use App\Common\Autocomplete\Http\AutocompleteHttpHelper;
use App\Customer\Service\Autocomplete\ClientAutocompleteService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/api/client', name: 'api_client_', format: 'json')]
final readonly class ClientController
{
    public function __construct(
        private AutocompleteHttpHelper $autocompleteHttpHelper,
        private ClientAutocompleteService $autocompleteService,
    ) {
    }

    #[Route(path: '/autocomplete', name: 'autocomplete', methods: ['GET'])]
    public function autocomplete(Request $request): JsonResponse
    {
        $results = $this->autocompleteService->search($this->autocompleteHttpHelper->query($request));

        return $this->autocompleteHttpHelper->response($request, $results);
    }
}
