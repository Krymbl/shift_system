<?php

declare(strict_types=1);

namespace App\Identity\Controller\Api;

use App\Common\Http\AutocompleteHttpHelper;
use App\Identity\Service\UserAutocompleteService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/api/user', name: 'api_user_', format: 'json')]
final readonly class UserController
{
    public function __construct(
        private UserAutocompleteService $service,
    ) {
    }

    #[Route(path: '/autocomplete', name: 'autocomplete', methods: ['GET'])]
    public function autocomplete(Request $request, AutocompleteHttpHelper $api): JsonResponse
    {
        $results = $this->service->search($api->query($request));

        return $api->response($request, $results);
    }
}
