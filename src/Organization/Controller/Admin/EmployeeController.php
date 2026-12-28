<?php

declare(strict_types=1);

namespace App\Organization\Controller\Admin;

use App\Identity\Dto\UserDto;
use App\Identity\Entity\User;
use App\Identity\Exception\UserDeactivatedException;
use App\Identity\Exception\UserEmailAlreadyTakenException;
use App\Identity\Exception\UserNotFoundException;
use App\Identity\Exception\UserPhoneAlreadyTakenException;
use App\Identity\Service\UserService;
use App\Identity\Voter\UserVoter;
use App\Organization\Dto\EmployeeDto;
use App\Organization\Dto\EmployeeLinkDto;
use App\Organization\Dto\EmployeeSaveDto;
use App\Organization\Dto\Filter\EmployeeAssignmentFilterDto;
use App\Organization\Dto\Filter\EmployeeFilterDto;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentDateException;
use App\Organization\Exception\Employee\EmployeeAlreadyExistsException;
use App\Organization\Exception\Employee\EmployeeAlreadyFiredException;
use App\Organization\Exception\Employee\EmployeeDeletionNotAllowedException;
use App\Organization\Exception\Employee\EmployeeFiredException;
use App\Organization\Exception\Employee\EmployeeHasActiveShiftException;
use App\Organization\Exception\Employee\EmployeeHasRelatedDataException;
use App\Organization\Exception\Employee\EmployeeLinkNotAllowedException;
use App\Organization\Exception\Employee\EmployeeNotFoundException;
use App\Organization\Exception\Employee\EmployeeReinstatementNotAllowedException;
use App\Organization\Form\EmployeeLinkType;
use App\Organization\Form\EmployeeSaveType;
use App\Organization\Form\Filter\EmployeeFilterType;
use App\Organization\Service\EmployeeAssignmentService;
use App\Organization\Service\EmployeeService;
use App\Organization\Voter\EmployeeVoter;
use App\Payroll\Voter\LedgerEntryVoter;
use App\Shift\Enum\ShiftStatus;
use App\Shift\Service\ShiftService;
use App\Task\Service\TaskService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route(path: '/admin/employee', name: 'admin_employee_')]
final class EmployeeController extends AbstractController
{
    public function __construct(
        private readonly EmployeeService $service,
        private readonly UserService $userService,
        #[Autowire(lazy: true)]
        private readonly EmployeeAssignmentService $assignmentService,
        #[Autowire(lazy: true)]
        private readonly ShiftService $shiftService,
        #[Autowire(lazy: true)]
        private readonly TaskService $taskService,
    ) {
    }

    /**
     * @throws AccessDeniedException
     * @throws EmployeeNotFoundException
     */
    #[Route(
        path: '/{id}/administrator/{action}',
        name: 'set_administrator',
        requirements: ['id' => '\d+', 'action' => 'grant|revoke'],
        methods: ['POST'],
    )]
    public function setAdministrator(
        int $id,
        string $action,
        Request $request,
        #[CurrentUser] User $actor,
    ): Response {
        $tokenId = 'employee_administrator_' . $action;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен');
        }

        try {
            $this->service->setAdministrator($id, $action === 'grant', $actor);
            $this->addFlash(
                'success',
                $action === 'grant' ? 'Права администратора выданы' : 'Права администратора сняты'
            );
        } catch (EmployeeFiredException | UserDeactivatedException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_employee_show', ['id' => $id]);
    }

    /**
     * @throws EmployeeNotFoundException
     */
    #[Route(path: '/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, #[CurrentUser] User $user): Response
    {
        $employee = $this->service->getById($id, withUser: true);
        $account = $employee->getUser();

        $locationIds = $this->assignmentService->getAccessibleLocationIds($user);
        $filters = new EmployeeAssignmentFilterDto();
        $filters->employeeId = $id;
        $filters->active = true;
        $shift = $this->shiftService->getActiveByUser($account, $locationIds);

        return $this->render('organization/admin/employee/show.html.twig', [
            'assignments' => $this->assignmentService->getPageByLocationIds($locationIds, 1, $filters)->getItems(),
            'shift' => $shift,
            'hasShifts' => $shift !== null || $this->shiftService->hasHistoryByUser($account, $locationIds),
            'tasks' => $shift?->getStatus() === ShiftStatus::OPEN
                ? $this->taskService->getUnfinishedByShift($shift, limit: 5)
                : [],
            'canAssign' => $locationIds !== [] && !$employee->isFired()
                && $this->isGranted(EmployeeVoter::MANAGE_ASSIGNMENTS, $employee),
            'canCorrect' => $this->isGranted(LedgerEntryVoter::CREATE_FOR_EMPLOYEE, $employee),
            'employee' => EmployeeDto::fromEmployee($employee),
            'userId' => $account->getId(),
            'firstLoginPending' => $account->isFirstLoginPending(),
            'canEdit' => !$account->isDeactivated() && $this->isGranted(UserVoter::EDIT, $account),
            'canChangeStatus' => $this->isGranted(
                $employee->isFired() ? EmployeeVoter::REINSTATE : EmployeeVoter::FIRE,
                $employee,
            ),
            'canDelete' => $this->isGranted(EmployeeVoter::DELETE, $employee)
                && !$this->service->hasRelatedData($employee),
        ]);
    }

    #[Route(path: '/', name: 'list', methods: ['GET'])]
    public function list(Request $request, #[CurrentUser] User $user): Response
    {
        $filters = new EmployeeFilterDto();
        $form = $this->createForm(EmployeeFilterType::class, $filters, [
            'super_admin' => $user->isSuperAdmin(),
        ]);
        $form->handleRequest($request);

        $parameters = ['form' => $form];
        if (!$form->isSubmitted() || $form->isValid()) {
            $page = $this->service->getPage($request->query->getInt('page', 1), $filters);
            $parameters['page'] = $page;
            $parameters['summaries'] = $this->assignmentService->getActiveSummariesByEmployee(
                $page->getItems(),
                $user,
                $filters->locationId,
            );
        }

        return $this->render('organization/admin/employee/list.html.twig', $parameters);
    }

    #[Route(path: '/create', name: 'create', methods: ['GET', 'POST'])]
    public function create(Request $request): Response
    {
        $dto = new EmployeeSaveDto();
        $form = $this->createForm(EmployeeSaveType::class, $dto, [
            'mode' => 'create',
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $employee = $this->service->create($dto);
                $this->addFlash('success', 'Сотрудник создан');

                return $this->redirectToRoute('admin_employee_show', ['id' => $employee->getId()]);
            } catch (UserPhoneAlreadyTakenException $e) {
                $form->get('user')->get('phone')->addError(new FormError($e->getMessage()));
            } catch (UserEmailAlreadyTakenException) {
                $form->get('user')->get('email')->addError(new FormError(
                    'Учётная запись с такой почтой уже есть. Привяжите сотрудника из карточки пользователя'
                ));
            }
        }

        return $this->render('organization/admin/employee/create.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws EmployeeNotFoundException
     */
    #[Route(path: '/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request, #[CurrentUser] User $user): Response
    {
        $employee = $this->service->getById($id, withUser: true);
        $account = $employee->getUser();
        $this->denyAccessUnlessGranted(UserVoter::EDIT, $account);

        try {
            $this->userService->ensureActive($account);
            $this->service->ensureEmployed($employee);
        } catch (UserDeactivatedException | EmployeeFiredException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('admin_employee_show', ['id' => $id]);
        }

        $dto = EmployeeSaveDto::fromEmployee($employee);

        $form = $this->createForm(EmployeeSaveType::class, $dto, [
            'mode' => 'edit',
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->service->update($id, $dto, $user);
                $this->addFlash('success', 'Данные сотрудника обновлены');

                return $this->redirectToRoute('admin_employee_show', ['id' => $employee->getId()]);
            } catch (UserPhoneAlreadyTakenException $e) {
                $form->get('user')->get('phone')->addError(new FormError($e->getMessage()));
            } catch (EmployeeFiredException | UserDeactivatedException $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->redirectToRoute('admin_employee_show', ['id' => $id], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('organization/admin/employee/edit.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws UserNotFoundException
     */
    #[Route(path: '/link/{userId}', name: 'link', requirements: ['userId' => '\d+'], methods: ['GET', 'POST'])]
    public function link(int $userId, Request $request, #[CurrentUser] User $actor): Response
    {
        $user = $this->userService->getById($userId);
        $this->denyAccessUnlessGranted(UserVoter::MANAGE, $user);

        if (!$this->isGranted(UserVoter::LINK_EMPLOYEE, $user)) {
            $this->addFlash(
                'error',
                $user->isDeactivated() ? 'Пользователь деактивирован' : 'Профиль сотрудника уже привязан'
            );

            return $this->redirectToRoute('admin_user_show', ['id' => $userId]);
        }

        $dto = new EmployeeLinkDto();
        $form = $this->createForm(EmployeeLinkType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $employee = $this->service->link($userId, $actor);
                $this->addFlash('success', 'Сотрудник привязан');

                return $this->redirectToRoute('admin_employee_show', ['id' => $employee->getId()]);
            } catch (EmployeeAlreadyExistsException | EmployeeLinkNotAllowedException $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->redirectToRoute('admin_user_show', ['id' => $userId], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('organization/admin/employee/link.html.twig', [
            'form' => $form,
            'user' => UserDto::fromUser($user),
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws EmployeeNotFoundException
     */
    #[Route(path: '/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(id: 'employee_delete')]
    public function delete(int $id, #[CurrentUser] User $user): Response
    {
        $employee = $this->service->getById($id, withUser: true);
        $this->denyAccessUnlessGranted(UserVoter::MANAGE, $employee->getUser());

        try {
            $this->service->delete($id, $user);
            $this->addFlash('success', "Успешно удален сотрудник с id $id");
        } catch (EmployeeDeletionNotAllowedException | EmployeeHasRelatedDataException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('admin_employee_show', ['id' => $id]);
        }

        return $this->redirectToRoute('admin_employee_list');
    }

    /**
     * @throws AccessDeniedException
     * @throws EmployeeNotFoundException
     */
    #[Route(
        path: '/{id}/{action}',
        name: 'change_status',
        requirements: ['action' => 'fire|reinstate', 'id' => '\d+'],
        methods: ['POST'],
    )]
    public function changeStatus(int $id, string $action, Request $request, #[CurrentUser] User $user): Response
    {
        $tokenId = 'employee_' . $action;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен');
        }

        $employee = $this->service->getById($id, withUser: true);
        $this->denyAccessUnlessGranted(UserVoter::MANAGE, $employee->getUser());

        try {
            if ($action === 'reinstate') {
                $this->service->reinstate($id, $user);
                $message = 'Сотрудник восстановлен';
            } else {
                $this->service->fire($id, $user);
                $message = 'Сотрудник уволен';
            }

            $this->addFlash('success', $message);
        } catch (
            EmployeeAssignmentDateException
            | EmployeeHasActiveShiftException
            | EmployeeAlreadyFiredException
            | EmployeeReinstatementNotAllowedException $e
        ) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_employee_show', ['id' => $id]);
    }
}
