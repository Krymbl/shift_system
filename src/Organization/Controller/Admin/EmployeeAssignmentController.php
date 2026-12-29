<?php

declare(strict_types=1);

namespace App\Organization\Controller\Admin;

use App\Identity\Entity\User;
use App\Organization\Dto\EmployeeAssignmentSaveDto;
use App\Organization\Dto\Filter\EmployeeAssignmentFilterDto;
use App\Organization\Entity\EmployeeAssignment;
use App\Organization\Exception\Department\DepartmentClosedException;
use App\Organization\Exception\Department\DepartmentNotFoundException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentAlreadyEndedException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentAlreadyExistsException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentDateException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentEndedException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentHasActiveShiftException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentHasRelatedDataException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentNotEndedException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentNotFoundException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentTransferException;
use App\Organization\Exception\Employee\EmployeeFiredException;
use App\Organization\Exception\Employee\EmployeeNotFoundException;
use App\Organization\Exception\Location\LocationClosedException;
use App\Organization\Exception\Location\LocationNotFoundException;
use App\Organization\Exception\Position\PositionArchivedException;
use App\Organization\Exception\Position\PositionNotFoundException;
use App\Organization\Form\EmployeeAssignmentSaveType;
use App\Organization\Form\Filter\EmployeeAssignmentFilterType;
use App\Organization\Service\DepartmentService;
use App\Organization\Service\EmployeeAssignmentService;
use App\Organization\Service\EmployeeService;
use App\Organization\Voter\EmployeeVoter;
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

#[Route(path: '/admin/employee-assignment', name: 'admin_employee-assignment_')]
final class EmployeeAssignmentController extends AbstractController
{
    public function __construct(
        private readonly EmployeeAssignmentService $service,
        private readonly DepartmentService $departmentService,
        #[Autowire(lazy: true)]
        private readonly EmployeeService $employeeService,
    ) {
    }

    /**
     * @throws AccessDeniedException
     * @throws EmployeeAssignmentNotFoundException
     */
    #[Route(path: '/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $assignment = $this->getAccessibleAssignment($id);

        return $this->render('organization/admin/employee_assignment/show.html.twig', [
            'assignment' => $assignment,
            'canEndAssignment' => $this->isGranted(EmployeeVoter::END_ASSIGNMENT, $assignment->getEmployee()),
            'canManageAssignments' => $this->isGranted(
                EmployeeVoter::MANAGE_ASSIGNMENTS,
                $assignment->getEmployee(),
            ),
        ]);
    }

    #[Route(path: '/', name: 'list', methods: ['GET'])]
    public function list(Request $request, #[CurrentUser] User $user): Response
    {
        $locationIds = $this->service->getAccessibleLocationIds($user);

        $filters = new EmployeeAssignmentFilterDto();
        $form = $this->createForm(EmployeeAssignmentFilterType::class, $filters, [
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

        return $this->render('organization/admin/employee_assignment/list.html.twig', $parameters);
    }

    /**
     * @throws AccessDeniedException
     * @throws DepartmentNotFoundException
     * @throws EmployeeNotFoundException
     * @throws LocationNotFoundException
     * @throws PositionNotFoundException
     */
    #[Route(path: '/create', name: 'create', methods: ['GET', 'POST'])]
    public function create(Request $request, #[CurrentUser] User $user): Response
    {
        $dto = new EmployeeAssignmentSaveDto();
        if ($request->isMethod('GET') && $request->query->has('departmentId')) {
            $department = $this->departmentService->getById(
                $request->query->getInt('departmentId'),
                withLocation: true,
            );
            $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $department->getLocation());
            if (!$department->isClosed() && !$department->getLocation()->isClosed()) {
                $dto->departmentId = $department->getId();
            }
        }
        if ($request->isMethod('GET') && $request->query->has('employeeId')) {
            $employee = $this->employeeService->getById($request->query->getInt('employeeId'), withUser: true);
            $this->denyAccessUnlessGranted(EmployeeVoter::MANAGE_ASSIGNMENTS, $employee);
            if (!$employee->isFired()) {
                $dto->employeeId = $employee->getId();
            }
        }

        $form = $this->createForm(EmployeeAssignmentSaveType::class, $dto, [
            'actor' => $user,
            'mode' => 'create',
            'location_ids' => $this->service->getAccessibleLocationIds($user),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $department = $this->departmentService->getById($dto->departmentId, withLocation: true);
                $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $department->getLocation());
                $assignment = $this->service->create($dto, $user);
                $this->addFlash('success', 'Сотрудник назначен');

                return $this->redirectToRoute('admin_employee-assignment_show', ['id' => $assignment->getId()]);
            } catch (EmployeeFiredException $e) {
                $form->get('employeeId')->addError(new FormError($e->getMessage()));
            } catch (PositionArchivedException $e) {
                $form->get('positionId')->addError(new FormError($e->getMessage()));
            } catch (DepartmentClosedException | LocationClosedException $e) {
                $form->get('departmentId')->addError(new FormError($e->getMessage()));
            } catch (EmployeeAssignmentDateException | EmployeeAssignmentAlreadyExistsException $e) {
                $form->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('organization/admin/employee_assignment/create.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws DepartmentNotFoundException
     * @throws EmployeeAssignmentNotFoundException
     * @throws EmployeeNotFoundException
     * @throws LocationNotFoundException
     * @throws PositionNotFoundException
     */
    #[Route(path: '/{id}/transfer', name: 'transfer', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function transfer(int $id, Request $request, #[CurrentUser] User $user): Response
    {
        $assignment = $this->getAccessibleAssignment($id, EmployeeVoter::MANAGE_ASSIGNMENTS);
        if ($assignment->isEnded()) {
            return $this->redirectToRoute('admin_employee-assignment_show', ['id' => $id]);
        }

        $dto = EmployeeAssignmentSaveDto::fromEmployeeAssignment($assignment);
        $form = $this->createForm(EmployeeAssignmentSaveType::class, $dto, [
            'mode' => 'transfer',
            'location_ids' => $this->service->getAccessibleLocationIds($user),
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $department = $this->departmentService->getById($dto->departmentId, withLocation: true);
            $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $department->getLocation());
            try {
                $newAssignment = $this->service->transfer($id, $dto, $user);
                $this->addFlash('success', 'Сотрудник переведён');

                return $this->redirectToRoute('admin_employee-assignment_show', ['id' => $newAssignment->getId()]);
            } catch (
                EmployeeAssignmentHasActiveShiftException
                | EmployeeAssignmentTransferException
                | EmployeeAssignmentDateException
                | EmployeeAssignmentAlreadyExistsException
                | EmployeeAssignmentEndedException
                | EmployeeFiredException
                | PositionArchivedException
                | DepartmentClosedException
                | LocationClosedException $e
            ) {
                $form->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('organization/admin/employee_assignment/transfer.html.twig', ['form' => $form]);
    }

    /**
     * @throws AccessDeniedException
     * @throws EmployeeAssignmentNotFoundException
     * @throws EmployeeNotFoundException
     */
    #[Route(path: '/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request, #[CurrentUser] User $user): Response
    {
        $assignment = $this->getAccessibleAssignment($id, EmployeeVoter::MANAGE_ASSIGNMENTS);
        if ($assignment->isEnded()) {
            return $this->redirectToRoute('admin_employee-assignment_show', ['id' => $id]);
        }

        $dto = EmployeeAssignmentSaveDto::fromEmployeeAssignment($assignment);

        $form = $this->createForm(EmployeeAssignmentSaveType::class, $dto, [
            'mode' => 'edit',
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->service->update($id, $dto, $user);
                $this->addFlash('success', 'Данные назначения сотрудника изменены');

                return $this->redirectToRoute('admin_employee-assignment_show', ['id' => $id]);
            } catch (EmployeeAssignmentEndedException $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->redirectToRoute('admin_employee-assignment_show', ['id' => $id]);
            }
        }

        return $this->render('organization/admin/employee_assignment/edit.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws EmployeeAssignmentNotFoundException
     * @throws EmployeeNotFoundException
     */
    #[Route(path: '/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(id: 'employee-assignment_delete')]
    public function delete(int $id, #[CurrentUser] User $user): Response
    {
        $this->getAccessibleAssignment($id, EmployeeVoter::MANAGE_ASSIGNMENTS);

        try {
            $this->service->delete($id, $user);
            $this->addFlash('success', 'Удалено назначение сотрудника');

            return $this->redirectToRoute('admin_employee-assignment_list');
        } catch (EmployeeAssignmentHasRelatedDataException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_employee-assignment_show', ['id' => $id]);
    }

    /**
     * @throws AccessDeniedException
     * @throws DepartmentNotFoundException
     * @throws EmployeeAssignmentNotFoundException
     * @throws EmployeeNotFoundException
     * @throws LocationNotFoundException
     * @throws PositionNotFoundException
     */
    #[Route(
        path: '/{id}/{action}',
        name: 'change_status',
        requirements: ['action' => 'end|reinstate', 'id' => '\d+'],
        methods: ['POST'],
    )]
    public function changeStatus(int $id, string $action, Request $request, #[CurrentUser] User $user): Response
    {
        $attribute = $action === 'end' ? EmployeeVoter::END_ASSIGNMENT : EmployeeVoter::MANAGE_ASSIGNMENTS;
        $this->getAccessibleAssignment($id, $attribute);

        $tokenId = 'employee-assignment_' . $action;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен');
        }

        try {
            if ($action === 'reinstate') {
                $this->service->reinstate($id, $user);
                $message = 'Назначение сотрудника восстановлено';
            } else {
                $this->service->end($id, $user);
                $message = 'Назначение сотрудника окончено';
            }

            $this->addFlash('success', $message);
            if ($action === 'end' && !$user->isSuperAdmin()) {
                return $this->redirectToRoute('admin_employee-assignment_list');
            }
        } catch (
            EmployeeAssignmentHasActiveShiftException
            | EmployeeAssignmentDateException
            | EmployeeAssignmentAlreadyExistsException
            | EmployeeAssignmentNotEndedException
            | EmployeeAssignmentAlreadyEndedException
            | EmployeeFiredException
            | PositionArchivedException
            | DepartmentClosedException
            | LocationClosedException $e
        ) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_employee-assignment_show', ['id' => $id]);
    }

    /**
     * @throws AccessDeniedException
     * @throws EmployeeAssignmentNotFoundException
     */
    private function getAccessibleAssignment(int $id, ?string $attribute = null): EmployeeAssignment
    {
        $assignment = $this->service->getById($id, withRelations: true);
        $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $assignment->getDepartment()->getLocation());

        if ($attribute !== null) {
            $this->denyAccessUnlessGranted($attribute, $assignment->getEmployee());
        }

        return $assignment;
    }
}
