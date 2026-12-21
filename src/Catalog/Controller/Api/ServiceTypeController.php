<?php

declare(strict_types=1);

namespace App\Catalog\Controller\Api;

use App\Catalog\Exception\ServiceType\ServiceTypeArchivedException;
use App\Catalog\Exception\ServiceType\ServiceTypeNotFoundException;
use App\Catalog\Service\ServiceTypeService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/api/service-type', name: 'api_service-type_', format: 'json')]
final readonly class ServiceTypeController
{
    public function __construct(
        private ServiceTypeService $service,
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
}
