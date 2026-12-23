<?php

declare(strict_types=1);

namespace App\Customer\Controller\Api;

use App\Common\Http\AutocompleteHttpHelper;
use App\Customer\Service\ClientAutocompleteService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/api/client', name: 'api_client_', format: 'json')]
final readonly class ClientController
{
    public function __construct(
        private ClientAutocompleteService $service
    )
    {

    }
    #[Route(path: '/autocomplete', name: 'autocomplete', methods: ['GET'])]
    public function autocomplete(Request $request,AutocompleteHttpHelper $api): JsonResponse
    {
        $results = $this->service->search($api->query($request));

        return $api->response($request, $results);
    }
}
