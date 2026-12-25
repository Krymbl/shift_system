<?php

declare(strict_types=1);

namespace App\Organization\Controller\Admin;

use App\Identity\Dto\UserDto;
use App\Identity\Entity\User;
use App\Identity\Exception\UserDeactivatedException;
use App\Identity\Exception\UserEmailAlreadyTakenException;
use App\Identity\Exception\UserNotFoundException;
use App\Identity\Exception\UserPhoneAlreadyTakenException;
use App\Identity\Security\UserManagementPolicy;
use App\Identity\Service\UserService;
use App\Identity\Voter\UserVoter;
use App\Organization\Dto\EmployeeDto;
use App\Organization\Dto\EmployeeLinkDto;
use App\Organization\Dto\EmployeeSaveDto;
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
use App\Organization\Service\EmployeeService;
use App\Organization\Voter\EmployeeVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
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
        private readonly UserManagementPolicy $managementPolicy,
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
    public function setAdministrator(int $id, string $action, Request $request): Response
    {
        $tokenId = 'employee_administrator_' . $action;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен');
        }

        try {
            $this->service->setAdministrator($id, $action === 'grant');
            $this->addFlash('success', $action === 'grant' ? 'Права администратора выданы' : 'Права администратора сняты');
        } catch (EmployeeFiredException | UserDeactivatedException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_employee_show', ['id' => $id]);
    }

    /**
     * @throws EmployeeNotFoundException
     */
    #[Route(path: '/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        $employee = $this->service->getById($id, withUser: true);

        return $this->render('organization/admin/employee/show.html.twig', [
            'employee' => EmployeeDto::fromEmployee($employee),
            'userId' => $employee->getUser()->getId(),
            'firstLoginPending' => $employee->getUser()->isFirstLoginPending(),
            'canEdit' => $this->isGranted(UserVoter::EDIT, $employee->getUser()),
            'canChangeStatus' => $this->isGranted(
                $employee->isFired() ? EmployeeVoter::REINSTATE : EmployeeVoter::FIRE,
                $employee,
            ),
            'canDelete' => $this->isGranted(EmployeeVoter::DELETE, $employee)
                && !$this->service->hasRelatedData($employee),
        ]);
    }

    #[Route(path: '/', name: 'list', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $filters = new EmployeeFilterDto();
        $form = $this->createForm(EmployeeFilterType::class, $filters);
        $form->handleRequest($request);

        $parameters = ['form' => $form];
        if (!$form->isSubmitted() || $form->isValid()) {
            $parameters['page'] = $this->service->getPage($request->query->getInt('page', 1), $filters);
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
        try {
            $this->denyAccessUnlessGranted(UserVoter::EDIT, $account);
        } catch (AccessDeniedException $e) {
            if (!$account->isDeactivated() || !$this->managementPolicy->canManage($user, $account)) {
                throw $e;
            }

            $this->addFlash('error', new UserDeactivatedException()->getMessage());

            return $this->redirectToRoute('admin_employee_show', ['id' => $id]);
        }

        if ($employee->isFired()) {
            $this->addFlash('error', new EmployeeFiredException()->getMessage());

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
        try {
            $this->denyAccessUnlessGranted(UserVoter::LINK_EMPLOYEE, $user);
        } catch (AccessDeniedException $e) {
            if (!$this->managementPolicy->canManage($actor, $user)) {
                throw $e;
            }

            $error = $user->isDeactivated()
                ? new UserDeactivatedException()
                : new EmployeeAlreadyExistsException();
            $this->addFlash('error', $error->getMessage());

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
        try {
            $this->denyAccessUnlessGranted(EmployeeVoter::DELETE, $employee);
        } catch (AccessDeniedException $e) {
            $account = $employee->getUser();
            if ($user->getId() === $account->getId() || !$this->managementPolicy->canManage($user, $account)) {
                throw $e;
            }

            $this->addFlash('error', 'Удалить профиль можно только до первого входа пользователя');

            return $this->redirectToRoute('admin_employee_show', ['id' => $id]);
        }

        try {
            $this->service->delete($id, $user);
            $this->addFlash('success', "Успешно удален сотрудник с id $id");
        } catch (EmployeeDeletionNotAllowedException | EmployeeHasRelatedDataException $e) {
            $this->addFlash('error', $e->getMessage());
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
        $attribute = $action === 'fire' ? EmployeeVoter::FIRE : EmployeeVoter::REINSTATE;
        $tokenId = 'employee_' . $action;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен');
        }

        $employee = $this->service->getById($id, withUser: true);
        try {
            $this->denyAccessUnlessGranted($attribute, $employee);
        } catch (AccessDeniedException $e) {
            $account = $employee->getUser();
            if ($user->getId() === $account->getId() || !$this->managementPolicy->canManage($user, $account)) {
                throw $e;
            }

            $message = match (true) {
                $action === 'fire' && $employee->isFired() => new EmployeeAlreadyFiredException()->getMessage(),
                $action === 'reinstate' && !$employee->isFired() => 'Сотрудник уже работает',
                $action === 'reinstate' && $account->isDeactivated() => 'Сначала активируйте учётную запись сотрудника',
                default => throw $e,
            };
            $this->addFlash('error', $message);

            return $this->redirectToRoute('admin_employee_show', ['id' => $id]);
        }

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
