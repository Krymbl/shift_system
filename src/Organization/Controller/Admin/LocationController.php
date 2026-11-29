<?php

declare(strict_types=1);

namespace App\Organization\Controller\Admin;

use App\Organization\Dto\LocationSaveDto;
use App\Organization\Exception\LocationAlreadyClosedException;
use App\Organization\Exception\LocationClosedException;
use App\Organization\Exception\LocationHasRelatedDataException;
use App\Organization\Exception\LocationNameAlreadyTakenException;
use App\Organization\Exception\LocationNotClosedException;
use App\Organization\Exception\LocationNotFoundException;
use App\Organization\Form\LocationSaveType;
use App\Organization\Service\LocationService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route(path: '/admin/location', name: 'admin_location_')]
final class LocationController extends AbstractController
{
    public function __construct(
        private readonly LocationService $locationService
    ) {
    }

    /**
     * @throws LocationNotFoundException
     */
    #[Route(path: '/{id}', name: 'index', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function index(int $id): Response
    {
        $location = $this->locationService->getById($id);

        return $this->render('organization/admin/location/index.html.twig', [
            'location' => $location,
        ]);
    }

    #[Route(path: '/', name: 'list', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function list(): Response
    {
        $location = $this->locationService->getAll();

        return $this->render('organization/admin/location/list.html.twig', [
            'location' => $location,
        ]);
    }

    /**
     * @throws UniqueConstraintViolationException
     */
    #[Route(path: '/create', name: 'create', methods: ['GET', 'POST'])]
    public function create(Request $request): Response
    {
        $dto = new LocationSaveDto();
        $form = $this->createForm(LocationSaveType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $location = $this->locationService->create($dto);
                $this->addFlash('success', 'Точка создана');

                return $this->redirectToRoute('admin_location_index', ['id' => $location->getId()]);
            } catch (LocationNameAlreadyTakenException $e) {
                $form->get('name')->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('organization/admin/location/create.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws UniqueConstraintViolationException
     * @throws LocationNotFoundException
     */
    #[Route(path: '/edit/{id}', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $location = $this->locationService->getById($id);
        $dto = LocationSaveDto::fromLocation($location);

        $form = $this->createForm(LocationSaveType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->locationService->update($location, $dto);
                $this->addFlash('success', 'Данные Точки обновлены');

                return $this->redirectToRoute('admin_location_index', ['id' => $location->getId()]);
            } catch (LocationNameAlreadyTakenException $e) {
                $form->get('name')->addError(new FormError($e->getMessage()));
            } catch (LocationClosedException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }

        return $this->render('organization/admin/location/edit.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws LocationNotFoundException
     */
    #[Route(path: '/delete/{id}', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(id: 'location_delete')]
    public function delete(int $id): Response
    {
        $location = $this->locationService->getById($id);
        try {
            $this->locationService->delete($location);
            $this->addFlash('success', "Успешно удалена Точка с id $id");

            return $this->redirectToRoute('location_list');
        } catch (LocationHasRelatedDataException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('location_index', ['id' => $location->getId()]);
    }

    #[Route(
        path: '/{action}/{id}',
        name: 'change_status',
        requirements: ['action' => 'open|close', 'id' => '\d+'],
        methods: ['POST'],
    )]
    public function changeStatus(int $id, string $action, Request $request): Response
    {
        $tokenId = 'location_'.$action;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен.');
        }

        $location = $this->locationService->getById($id);

        try {
            if ($action === 'open') {
                $this->locationService->open($location);
                $message = 'Точка открыта';
            } else {
                $this->locationService->close($location);
                $message = 'Точка закрыта';
            }

            $this->addFlash('success', $message);
        } catch (LocationAlreadyClosedException|LocationNotClosedException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_location_index', ['id' => $id]);
    }
}
