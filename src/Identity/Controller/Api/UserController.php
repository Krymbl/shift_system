<?php

declare(strict_types=1);

namespace App\Identity\Controller\Api;

use App\Common\Autocomplete\Http\AutocompleteHttpHelper;
use App\Identity\Service\Autocomplete\UserAutocompleteService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/api/user', name: 'api_user_', format: 'json')]
final readonly class UserController
{
    public function __construct(
        private AutocompleteHttpHelper $autocompleteHttpHelper,
        private UserAutocompleteService $autocompleteService,
    ) {
    }

    #[Route(path: '/autocomplete', name: 'autocomplete', methods: ['GET'])]
    public function autocomplete(Request $request): JsonResponse
    {
        $results = $this->autocompleteService->search($this->autocompleteHttpHelper->query($request));

        return $this->autocompleteHttpHelper->response($request, $results);
    }
}
