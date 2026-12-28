<?php

declare(strict_types=1);

namespace App\Catalog\Controller\Admin;

use App\Catalog\Dto\Filter\ServiceTypeFilterDto;
use App\Catalog\Dto\ServiceTypeSaveDto;
use App\Catalog\Exception\ServiceType\ServiceChecklistConflictException;
use App\Catalog\Exception\ServiceType\ServiceTypeAlreadyArchivedException;
use App\Catalog\Exception\ServiceType\ServiceTypeArchivedException;
use App\Catalog\Exception\ServiceType\ServiceTypeHasRelatedDataException;
use App\Catalog\Exception\ServiceType\ServiceTypeNameAlreadyTakenException;
use App\Catalog\Exception\ServiceType\ServiceTypeNotArchivedException;
use App\Catalog\Exception\ServiceType\ServiceTypeNotFoundException;
use App\Catalog\Form\Filter\ServiceTypeFilterType;
use App\Catalog\Form\ServiceTypeSaveType;
use App\Catalog\Service\ServiceTypeService;
use App\Identity\Entity\User;
use App\Organization\Exception\Position\PositionArchivedException;
use App\Organization\Exception\Position\PositionNotFoundException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route(path: '/admin/service-type', name: 'admin_service-type_')]
final class ServiceTypeController extends AbstractController
{
    public function __construct(
        private readonly ServiceTypeService $service,
    ) {
    }

    /**
     * @throws ServiceTypeNotFoundException
     */
    #[Route(path: '/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $serviceType = $this->service->getById($id, withChecklistItems: true);

        return $this->render('catalog/admin/service_type/show.html.twig', [
            'serviceType' => $serviceType,
        ]);
    }

    #[Route(path: '/', name: 'list', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $filters = new ServiceTypeFilterDto();
        $form = $this->createForm(ServiceTypeFilterType::class, $filters);
        $form->handleRequest($request);

        $parameters = ['form' => $form];
        if (!$form->isSubmitted() || $form->isValid()) {
            $parameters['page'] = $this->service->getPage($request->query->getInt('page', 1), $filters);
        }

        return $this->render('catalog/admin/service_type/list.html.twig', $parameters);
    }

    /** @throws PositionNotFoundException */
    #[Route(path: '/create', name: 'create', methods: ['GET', 'POST'])]
    public function create(Request $request, #[CurrentUser] User $actor): Response
    {
        $dto = new ServiceTypeSaveDto();
        $form = $this->createForm(ServiceTypeSaveType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $serviceType = $this->service->create($dto, $actor);
                $this->addFlash('success', 'Услуга создана');

                return $this->redirectToRoute('admin_service-type_show', ['id' => $serviceType->getId()]);
            } catch (ServiceTypeNameAlreadyTakenException $e) {
                $form->get('name')->addError(new FormError($e->getMessage()));
            } catch (PositionArchivedException $e) {
                $form->get('requiredPositionId')->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('catalog/admin/service_type/create.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws PositionNotFoundException
     * @throws ServiceTypeNotFoundException
     */
    #[Route(path: '/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request, #[CurrentUser] User $actor): Response
    {
        $serviceType = $this->service->getById($id, withChecklistItems: true);
        if ($serviceType->isArchived()) {
            $this->addFlash('error', new ServiceTypeArchivedException()->getMessage());

            return $this->redirectToRoute('admin_service-type_show', ['id' => $id]);
        }

        if ($request->isMethod('GET') && $serviceType->getRequiredPosition()?->isArchived()) {
            $this->addFlash('warning', 'Должность в архиве. Выберите другую или очистите поле');
        }

        $dto = ServiceTypeSaveDto::fromServiceType($serviceType);

        $form = $this->createForm(ServiceTypeSaveType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->service->update($id, $dto, $actor);
                $this->addFlash('success', 'Услуга изменена');

                return $this->redirectToRoute('admin_service-type_show', ['id' => $id]);
            } catch (ServiceChecklistConflictException $e) {
                $form->get('checklistItems')->addError(new FormError($e->getMessage()));
            } catch (ServiceTypeNameAlreadyTakenException $e) {
                $form->get('name')->addError(new FormError($e->getMessage()));
            } catch (PositionArchivedException $e) {
                $form->get('requiredPositionId')->addError(new FormError($e->getMessage()));
            } catch (ServiceTypeArchivedException $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->redirectToRoute('admin_service-type_show', ['id' => $id]);
            }
        }

        return $this->render('catalog/admin/service_type/edit.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws ServiceTypeNotFoundException
     */
    #[Route(path: '/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(id: 'service-type_delete')]
    public function delete(int $id): Response
    {
        try {
            $this->service->delete($id);
            $this->addFlash('success', 'Услуга удалена');

            return $this->redirectToRoute('admin_service-type_list');
        } catch (ServiceTypeHasRelatedDataException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_service-type_show', ['id' => $id]);
    }

    /**
     * @throws AccessDeniedException
     * @throws ServiceTypeNotFoundException
     */
    #[Route(
        path: '/{id}/{action}',
        name: 'change_status',
        requirements: ['action' => 'archive|reinstate', 'id' => '\d+'],
        methods: ['POST'],
    )]
    public function changeStatus(int $id, string $action, Request $request): Response
    {
        $tokenId = 'service-type_' . $action;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен');
        }

        try {
            if ($action === 'reinstate') {
                $this->service->reinstate(
                    $id,
                    $request->request->getInt('removeArchivedPositionId') ?: null
                );
                $message = 'Услуга восстановлена из архива';
            } else {
                $this->service->archive($id);
                $message = 'Услуга перенесена в архив';
            }

            $this->addFlash('success', $message);
        } catch (PositionArchivedException) {
            $this->addFlash('error', 'Должность в архиве. Подтвердите восстановление услуги без неё');
        } catch (ServiceTypeNotArchivedException | ServiceTypeAlreadyArchivedException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_service-type_show', ['id' => $id]);
    }
}
