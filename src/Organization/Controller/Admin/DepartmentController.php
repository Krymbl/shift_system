<?php

declare(strict_types=1);

namespace App\Organization\Controller\Admin;

use App\Identity\Entity\User;
use App\Organization\Dto\DepartmentSaveDto;
use App\Organization\Exception\ActiveWorkException;
use App\Organization\Exception\Department\DepartmentAlreadyClosedException;
use App\Organization\Exception\Department\DepartmentAlreadyOpenException;
use App\Organization\Exception\Department\DepartmentClosedException;
use App\Organization\Exception\Department\DepartmentHasRelatedDataException;
use App\Organization\Exception\Department\DepartmentNameAlreadyTakenException;
use App\Organization\Exception\Department\DepartmentNotFoundException;
use App\Organization\Exception\Location\LocationClosedException;
use App\Organization\Exception\Location\LocationNotFoundException;
use App\Organization\Form\DepartmentSaveType;
use App\Organization\Voter\LocationVoter;
use App\Organization\Service\DepartmentService;
use App\Organization\Service\EmployeeAssignmentService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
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
        private readonly EmployeeAssignmentService $assignments,
        private readonly DepartmentService $departmentService
    ) {
    }

    /**
     * @throws AccessDeniedException
     * @throws DepartmentNotFoundException
     */
    #[Route(path: '/{id}', name: 'index', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function index(int $id): Response
    {
        $department = $this->departmentService->getById($id);
        $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $department->getLocation());

        return $this->render('organization/admin/department/index.html.twig', [
            'department' => $department,
        ]);
    }

    #[Route(path: '/', name: 'list', methods: ['GET'])]
    public function list(#[CurrentUser] User $user): Response
    {
        $locationIds = $this->assignments->getAccessibleLocationIds($user);
        $departments = $this->departmentService->getAllByLocationIds($locationIds);

        return $this->render('organization/admin/department/list.html.twig', [
            'departments' => $departments,
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws LocationNotFoundException
     */
    #[Route(path: '/create', name: 'create', methods: ['GET', 'POST'])]
    public function create(Request $request, #[CurrentUser] User $user): Response
    {
        $dto = new DepartmentSaveDto();
        $form = $this->createForm(DepartmentSaveType::class, $dto, [
            'mode' => 'create',
            'location_ids' => $this->assignments->getAccessibleLocationIds($user),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $dto->location);
                $department = $this->departmentService->create($dto);
                $this->addFlash('success', 'Отдел создан');

                return $this->redirectToRoute('admin_department_index', ['id' => $department->getId()]);
            } catch (LocationClosedException $e) {
                $form->get('location')->addError(new FormError($e->getMessage()));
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
        $department = $this->departmentService->getById($id);
        $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $department->getLocation());
        if ($department->isClosed()) {
            return $this->redirectToRoute('admin_department_index', ['id' => $id]);
        }

        $dto = DepartmentSaveDto::fromDepartment($department);

        $form = $this->createForm(DepartmentSaveType::class, $dto, ['mode' => 'edit']);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->departmentService->update($department, $dto);
                $this->addFlash('success', 'Данные отдела обновлены');

                return $this->redirectToRoute('admin_department_index', ['id' => $department->getId()]);
            } catch (DepartmentNameAlreadyTakenException $e) {
                $form->get('name')->addError(new FormError($e->getMessage()));
            } catch (DepartmentClosedException | LocationClosedException $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->redirectToRoute('admin_department_index', ['id' => $id]);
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
        $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $this->departmentService->getById($id)->getLocation());
        try {
            $this->departmentService->delete($id);
            $this->addFlash('success', "Отдел с ID $id удалён");

            return $this->redirectToRoute('admin_department_list');
        } catch (DepartmentHasRelatedDataException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_department_index', ['id' => $id]);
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
    public function changeStatus(int $id, string $action, Request $request): Response
    {
        $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $this->departmentService->getById($id)->getLocation());
        $tokenId = 'department_' . $action;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен');
        }

        try {
            if ($action === 'reopen') {
                $this->departmentService->reopen($id);
                $message = 'Отдел открыт';
            } else {
                $this->departmentService->close($id);
                $message = 'Отдел закрыт';
            }

            $this->addFlash('success', $message);
            if ($action === 'close') {
                return $this->redirectToRoute('admin_department_list');
            }
        } catch (
            ActiveWorkException | DepartmentAlreadyClosedException | DepartmentAlreadyOpenException
            | DepartmentNameAlreadyTakenException | LocationClosedException $e
        ) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_department_index', ['id' => $id]);
    }
}
