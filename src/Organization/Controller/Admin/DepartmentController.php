<?php

declare(strict_types=1);

namespace App\Organization\Controller\Admin;

use App\Identity\Entity\User;
use App\Organization\Dto\DepartmentSaveDto;
use App\Organization\Dto\Filter\DepartmentFilterDto;
use App\Organization\Dto\Filter\EmployeeAssignmentFilterDto;
use App\Organization\Exception\Department\DepartmentAlreadyClosedException;
use App\Organization\Exception\Department\DepartmentAlreadyOpenException;
use App\Organization\Exception\Department\DepartmentClosedException;
use App\Organization\Exception\Department\DepartmentClosureException;
use App\Organization\Exception\Department\DepartmentHasRelatedDataException;
use App\Organization\Exception\Department\DepartmentNameAlreadyTakenException;
use App\Organization\Exception\Department\DepartmentNotFoundException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentDateException;
use App\Organization\Exception\Location\LocationClosedException;
use App\Organization\Exception\Location\LocationNotFoundException;
use App\Organization\Form\DepartmentSaveType;
use App\Organization\Form\Filter\DepartmentFilterType;
use App\Organization\Service\DepartmentService;
use App\Organization\Service\EmployeeAssignmentService;
use App\Organization\Service\LocationService;
use App\Organization\Voter\LocationVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route(path: '/admin/department', name: 'admin_department_')]
final class DepartmentController extends AbstractController
{
    public function __construct(
        private readonly EmployeeAssignmentService $employeeAssignmentService,
        private readonly DepartmentService $service,
        #[Autowire(lazy: true)]
        private readonly LocationService $locationService,
    ) {
    }

    /**
     * @throws AccessDeniedException
     * @throws DepartmentNotFoundException
     */
    #[Route(path: '/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $department = $this->service->getById($id, withLocation: true);
        $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $department->getLocation());

        $filters = new EmployeeAssignmentFilterDto();
        $filters->departmentId = $id;
        $filters->active = true;

        return $this->render('organization/admin/department/show.html.twig', [
            'assignments' => $this->employeeAssignmentService->getPageByLocationIds(
                [$department->getLocation()->getId()],
                1,
                $filters,
            )->getItems(),
            'department' => $department,
        ]);
    }

    #[Route(path: '/', name: 'list', methods: ['GET'])]
    public function list(Request $request, #[CurrentUser] User $user): Response
    {
        $locationIds = $this->employeeAssignmentService->getAccessibleLocationIds($user);

        $filters = new DepartmentFilterDto();
        $form = $this->createForm(DepartmentFilterType::class, $filters, [
            'location_ids' => $locationIds,
        ]);
        $form->handleRequest($request);

        $parameters = ['form' => $form, 'hasLocations' => $locationIds !== []];
        if (!$form->isSubmitted() || $form->isValid()) {
            $parameters['page'] = $this->service->getPageByLocationIds(
                $locationIds,
                $request->query->getInt('page', 1),
                $filters
            );
        }

        return $this->render('organization/admin/department/list.html.twig', $parameters);
    }

    /**
     * @throws AccessDeniedException
     * @throws LocationNotFoundException
     */
    #[Route(path: '/create', name: 'create', methods: ['GET', 'POST'])]
    public function create(Request $request, #[CurrentUser] User $user): Response
    {
        $dto = new DepartmentSaveDto();
        if ($request->isMethod('GET') && $request->query->has('locationId')) {
            $location = $this->locationService->getById($request->query->getInt('locationId'));
            $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $location);

            if (!$location->isClosed()) {
                $dto->locationId = $location->getId();
            }
        }

        $form = $this->createForm(DepartmentSaveType::class, $dto, [
            'mode' => 'create',
            'location_ids' => $this->employeeAssignmentService->getAccessibleLocationIds($user),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->denyAccessUnlessGranted(
                    LocationVoter::MANAGE,
                    $this->locationService->getById($dto->locationId),
                );
                $department = $this->service->create($dto);
                $this->addFlash('success', 'Отдел создан');

                return $this->redirectToRoute('admin_department_show', ['id' => $department->getId()]);
            } catch (LocationClosedException $e) {
                $form->get('locationId')->addError(new FormError($e->getMessage()));
            } catch (DepartmentNameAlreadyTakenException $e) {
                $form->get('name')->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('organization/admin/department/create.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws DepartmentNotFoundException
     * @throws LocationNotFoundException
     */
    #[Route(path: '/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $department = $this->service->getById($id, withLocation: true);
        $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $department->getLocation());
        if ($department->isClosed()) {
            return $this->redirectToRoute('admin_department_show', ['id' => $id]);
        }

        $dto = DepartmentSaveDto::fromDepartment($department);

        $form = $this->createForm(DepartmentSaveType::class, $dto, ['mode' => 'edit']);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->service->update($department, $dto);
                $this->addFlash('success', 'Данные отдела обновлены');

                return $this->redirectToRoute('admin_department_show', ['id' => $department->getId()]);
            } catch (DepartmentNameAlreadyTakenException $e) {
                $form->get('name')->addError(new FormError($e->getMessage()));
            } catch (DepartmentClosedException | LocationClosedException $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->redirectToRoute('admin_department_show', ['id' => $id]);
            }
        }

        return $this->render('organization/admin/department/edit.html.twig', [
            'department' => $department,
            'form' => $form,
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws DepartmentNotFoundException
     */
    #[Route(path: '/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(id: 'department_delete')]
    public function delete(int $id): Response
    {
        $this->denyAccessUnlessGranted(
            LocationVoter::MANAGE,
            $this->service->getById($id, withLocation: true)->getLocation(),
        );
        try {
            $this->service->delete($id);
            $this->addFlash('success', "Отдел с ID $id удалён");

            return $this->redirectToRoute('admin_department_list');
        } catch (DepartmentHasRelatedDataException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_department_show', ['id' => $id]);
    }

    /**
     * @throws AccessDeniedException
     * @throws DepartmentNotFoundException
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
        $this->denyAccessUnlessGranted(
            LocationVoter::MANAGE,
            $this->service->getById($id, withLocation: true)->getLocation(),
        );
        $tokenId = 'department_' . $action;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен');
        }

        try {
            if ($action === 'reopen') {
                $this->service->reopen($id);
                $message = 'Отдел открыт';
            } else {
                $this->service->close($id, $user);
                $message = 'Отдел закрыт';
            }

            $this->addFlash('success', $message);
            if ($action === 'close') {
                return $this->redirectToRoute('admin_department_list');
            }
        } catch (
            EmployeeAssignmentDateException
            | DepartmentClosureException
            | DepartmentAlreadyClosedException
            | DepartmentAlreadyOpenException
            | DepartmentNameAlreadyTakenException
            | LocationClosedException $e
        ) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_department_show', ['id' => $id]);
    }
}
