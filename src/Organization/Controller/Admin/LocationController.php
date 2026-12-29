<?php

declare(strict_types=1);

namespace App\Organization\Controller\Admin;

use App\Identity\Entity\User;
use App\Organization\Dto\Filter\DepartmentFilterDto;
use App\Organization\Dto\Filter\LocationFilterDto;
use App\Organization\Dto\LocationSaveDto;
use App\Organization\Exception\Department\DepartmentClosureException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentDateException;
use App\Organization\Exception\Location\LocationAlreadyClosedException;
use App\Organization\Exception\Location\LocationAlreadyOpenException;
use App\Organization\Exception\Location\LocationClosedException;
use App\Organization\Exception\Location\LocationHasRelatedDataException;
use App\Organization\Exception\Location\LocationHasUnfinishedWorkException;
use App\Organization\Exception\Location\LocationNameAlreadyTakenException;
use App\Organization\Exception\Location\LocationNotFoundException;
use App\Organization\Form\Filter\LocationFilterType;
use App\Organization\Form\LocationSaveType;
use App\Organization\Service\DepartmentService;
use App\Organization\Service\EmployeeAssignmentService;
use App\Organization\Service\LocationService;
use App\Organization\Voter\LocationVoter;
use App\Shift\Service\ShiftService;
use App\Task\Service\TaskService;
use App\WorkOrder\Service\WorkOrderService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route(path: '/admin/location', name: 'admin_location_')]
final class LocationController extends AbstractController
{
    public function __construct(
        private readonly EmployeeAssignmentService $employeeAssignmentService,
        private readonly LocationService $service,
        #[Autowire(lazy: true)]
        private readonly DepartmentService $departmentService,
        #[Autowire(lazy: true)]
        private readonly ShiftService $shiftService,
        #[Autowire(lazy: true)]
        private readonly TaskService $taskService,
        #[Autowire(lazy: true)]
        private readonly WorkOrderService $workOrderService,
    ) {
    }

    /**
     * @throws AccessDeniedException
     * @throws LocationNotFoundException
     */
    #[Route(path: '/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $location = $this->service->getById($id);
        $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $location);

        $filters = new DepartmentFilterDto();
        $filters->active = true;

        return $this->render('organization/admin/location/show.html.twig', [
            'departments' => $this->departmentService->getPageByLocationIds([$id], 1, $filters)->getItems(),
            'employeeCount' => $this->employeeAssignmentService->countEmployeesAtLocation($location),
            'shiftCount' => $this->shiftService->countOpenAtLocation($location),
            'orderCount' => $this->workOrderService->countOpenAtLocation($location),
            'taskCount' => $this->taskService->countUnfinishedAtLocation($location),
            'location' => $location,
        ]);
    }

    #[Route(path: '/', name: 'list', methods: ['GET'])]
    public function list(Request $request, #[CurrentUser] User $user): Response
    {
        $locationIds = $this->employeeAssignmentService->getAccessibleLocationIds($user);

        $filters = new LocationFilterDto();
        $form = $this->createForm(LocationFilterType::class, $filters, [
            'location_ids' => $locationIds,
        ]);
        $form->handleRequest($request);

        $parameters = ['form' => $form, 'hasLocations' => $locationIds !== []];
        if (!$form->isSubmitted() || $form->isValid()) {
            $parameters['page'] = $this->service->getPageByLocationIds(
                $locationIds,
                $request->query->getInt('page', 1),
                $filters,
            );
        }

        return $this->render('organization/admin/location/list.html.twig', $parameters);
    }

    #[Route(path: '/create', name: 'create', methods: ['GET', 'POST'])]
    public function create(Request $request): Response
    {
        $dto = new LocationSaveDto();
        $form = $this->createForm(LocationSaveType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $location = $this->service->create($dto);
                $this->addFlash('success', 'Точка создана');

                return $this->redirectToRoute('admin_location_show', ['id' => $location->getId()]);
            } catch (LocationNameAlreadyTakenException $e) {
                $form->get('name')->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('organization/admin/location/create.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws LocationNotFoundException
     */
    #[Route(path: '/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $location = $this->service->getById($id);
        $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $location);
        if ($location->isClosed()) {
            return $this->redirectToRoute('admin_location_show', ['id' => $id]);
        }

        $dto = LocationSaveDto::fromLocation($location);

        $form = $this->createForm(LocationSaveType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->service->update($id, $dto);
                $this->addFlash('success', 'Данные Точки обновлены');

                return $this->redirectToRoute('admin_location_show', ['id' => $location->getId()]);
            } catch (LocationNameAlreadyTakenException $e) {
                $form->get('name')->addError(new FormError($e->getMessage()));
            } catch (LocationClosedException $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->redirectToRoute('admin_location_show', ['id' => $id]);
            }
        }

        return $this->render('organization/admin/location/edit.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws LocationNotFoundException
     */
    #[Route(path: '/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(id: 'location_delete')]
    public function delete(int $id): Response
    {
        $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $this->service->getById($id));
        try {
            $this->service->delete($id);
            $this->addFlash('success', "Успешно удалена Точка с id $id");

            return $this->redirectToRoute('admin_location_list');
        } catch (LocationHasRelatedDataException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_location_show', ['id' => $id]);
    }

    /**
     * @throws AccessDeniedException
     * @throws LocationNotFoundException
     */
    #[Route(
        path: '/{id}/{action}',
        name: 'change_status',
        requirements: ['action' => 'reopen|close', 'id' => '\d+'],
        methods: ['POST'],
    )]
    public function changeStatus(int $id, string $action, Request $request, #[CurrentUser] User $user): Response
    {
        $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $this->service->getById($id));
        $tokenId = 'location_' . $action;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен');
        }

        try {
            if ($action === 'reopen') {
                $this->service->reopen($id);
                $message = 'Точка открыта';
            } else {
                $this->service->close($id, $user);
                $message = 'Точка закрыта';
            }

            $this->addFlash('success', $message);
            if ($action === 'close' && !$user->isSuperAdmin()) {
                return $this->redirectToRoute('admin_location_list');
            }
        } catch (
            EmployeeAssignmentDateException
            | DepartmentClosureException
            | LocationHasUnfinishedWorkException
            | LocationAlreadyClosedException
            | LocationAlreadyOpenException $e
        ) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_location_show', ['id' => $id]);
    }
}
