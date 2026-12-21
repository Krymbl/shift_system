<?php

declare(strict_types=1);

namespace App\Identity\Controller\Api;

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
    public function autocomplete(Request $request): JsonResponse
    {
        return new JsonResponse([
            'results' => $this->service->getForAutocomplete($request->query->getString('query')),
        ], headers: ['Cache-Control' => 'no-store']);
    }
}
