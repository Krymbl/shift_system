<?php

declare(strict_types=1);

namespace App\Catalog\Controller\Api;

use App\Catalog\Exception\ServiceType\ServiceTypeArchivedException;
use App\Catalog\Exception\ServiceType\ServiceTypeNotFoundException;
use App\Catalog\Service\Autocomplete\ServiceTypeAutocompleteService;
use App\Catalog\Service\ServiceTypeService;
use App\Common\Autocomplete\Http\AutocompleteHttpHelper;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/api/service-type', name: 'api_service-type_', format: 'json')]
final readonly class ServiceTypeController
{
    public function __construct(
        private ServiceTypeService $service,
        private AutocompleteHttpHelper $autocompleteHttpHelper,
        private ServiceTypeAutocompleteService $autocompleteService,
    ) {
    }

    /**
     * @throws ServiceTypeNotFoundException
     * @throws ServiceTypeArchivedException
     */
    #[Route(path: '/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        return new JsonResponse($this->service->getDetails($id));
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
