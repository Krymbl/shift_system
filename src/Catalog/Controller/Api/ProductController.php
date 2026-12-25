<?php

declare(strict_types=1);

namespace App\Catalog\Controller\Api;

use App\Catalog\Service\Autocomplete\ProductAutocompleteService;
use App\Common\Autocomplete\Http\AutocompleteHttpHelper;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/api/product', name: 'api_product_', format: 'json')]
final readonly class ProductController
{
    public function __construct(
        private AutocompleteHttpHelper $autocompleteHttpHelper,
        private ProductAutocompleteService $autocompleteService,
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
