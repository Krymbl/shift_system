<?php

declare(strict_types=1);

namespace App\Organization\Controller\Admin;

use App\Organization\Dto\EmployeeAssignmentSaveDto;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentAlreadyEndedException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentAlreadyExistsException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentEndedException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentHasRelatedDataException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentNotEndedException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentNotFoundException;
use App\Organization\Form\EmployeeAssignmentSaveType;
use App\Organization\Service\EmployeeAssignmentService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route(path: '/admin/employee-assignment', name: 'admin_employee-assignment_')]
final class EmployeeAssignmentController extends AbstractController
{
    public function __construct(
        private readonly EmployeeAssignmentService $service,
    ) {
    }

    /**
     * @throws EmployeeAssignmentNotFoundException
     */
    #[Route(path: '/{id}', name: 'index', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function index(int $id): Response
    {
        $assignment = $this->service->getById($id);

        return $this->render('organization/admin/employee-assignment/index.html.twig', [
            'assignment' => $assignment,
        ]);
    }

    #[Route(path: '/', name: 'list', methods: ['GET'])]
    public function list(): Response
    {
        $assignments = $this->service->getAll();

        return $this->render('organization/admin/employee-assignment/list.html.twig', [
            'assignments' => $assignments,
        ]);
    }

    /**
     * @throws UniqueConstraintViolationException
     */
    #[Route(path: '/create', name: 'create', methods: ['GET', 'POST'])]
    public function create(Request $request): Response
    {
        $dto = new EmployeeAssignmentSaveDto();
        $form = $this->createForm(EmployeeAssignmentSaveType::class, $dto, [
            'mode' => 'create',
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $assignment = $this->service->create($dto);
                $this->addFlash('success', 'Сотрудник назначен');

                return $this->redirectToRoute('admin_employee-assignment_index', ['id' => $assignment->getId()]);
            } catch (EmployeeAssignmentAlreadyExistsException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }

        return $this->render('organization/admin/employee-assignment/create.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws EmployeeAssignmentNotFoundException
     * @throws UniqueConstraintViolationException
     */
    #[Route(path: '/edit/{id}', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $assignment = $this->service->getById($id);
        $dto = EmployeeAssignmentSaveDto::fromEmployeeAssignment($assignment);

        $form = $this->createForm(EmployeeAssignmentSaveType::class, $dto, [
            'mode' => 'edit',
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->service->update($assignment, $dto);
                $this->addFlash('success', 'Данные назначения сотрудника изменены');

                return $this->redirectToRoute('admin_employee-assignment_index', ['id' => $id]);
            } catch (EmployeeAssignmentAlreadyExistsException|EmployeeAssignmentEndedException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }

        return $this->render('organization/admin/employee-assignment/edit.html.twig', [
            'form' => $form,
        ]);
    }

    /**
     * @throws EmployeeAssignmentNotFoundException
     */
    #[Route(path: '/delete/{id}', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(id: 'employee-assignment_delete')]
    public function delete(int $id): Response
    {
        try {
            $this->service->delete($id);
            $this->addFlash('success', 'Удалено назначение сотрудника');

            return $this->redirectToRoute('admin_employee-assignment_list');
        } catch (EmployeeAssignmentHasRelatedDataException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_employee-assignment_index', ['id' => $id]);
    }

    /**
     * @throws UniqueConstraintViolationException
     * @throws EmployeeAssignmentNotFoundException
     */
    #[Route(
        path: '/{action}/{id}',
        name: 'change_status',
        requirements: ['action' => 'end|reinstate', 'id' => '\d+'],
        methods: ['POST'],
    )]
    public function changeStatus(int $id, string $action, Request $request): Response
    {
        $tokenId = 'employee-assignment_'.$action;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен');
        }

        try {
            if ($action === 'reinstate') {
                $this->service->reinstate($id);
                $message = 'Назначение сотрудника восстановлено';
            } else {
                $this->service->end($id);
                $message = 'Назначение сотрудника окончено';
            }

            $this->addFlash('success', $message);
        } catch (
            EmployeeAssignmentAlreadyExistsException|EmployeeAssignmentNotEndedException
            |EmployeeAssignmentAlreadyEndedException $e)
        {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_employee-assignment_index', ['id' => $id]);
    }
}
