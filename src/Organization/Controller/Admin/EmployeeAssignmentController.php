<?php

declare(strict_types=1);

namespace App\Organization\Controller\Admin;

use App\Organization\Dto\EmployeeAssignmentSaveDto;
use App\Organization\Service\EmployeeAssignmentService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/admin/employee-assignment', name: 'admin_employee-assignment_')]
final class EmployeeAssignmentController extends AbstractController
{
    public function __construct(
        private readonly EmployeeAssignmentService $service,
    )
    {
    }

    #[Route(path: '/{id}', name: 'index', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function index(int $id): Response
    {
        $assignment = $this->service->getById($id);

        return $this->render('organization/admin/assignment/index.html.twig', [
            'assignment' => $assignment,
        ]);
    }

    #[Route(path: '/', name: 'list', methods: ['GET'])]
    public function list(): Response
    {
        $assignment = $this->service->getAll();

        return $this->render('organization/admin/assignment/list.html.twig', [
            'assignment' => $assignment,
        ]);
    }

    #[Route(path: '/create', name: 'create', methods: ['GET', 'POST'])]
    public function create(Request $request): Response
    {
        $dto = new EmployeeAssignmentSaveDto();
        $form = $this->createForm(EmployeeSaveType::class, $dto, [
            'mode' => 'create',
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $employee = $this->employeeService->create($dto);
                $this->addFlash('success', 'Сотрудник создан');

                return $this->redirectToRoute('admin_employee_index', ['id' => $employee->getId()]);
            } catch (UserPhoneAlreadyTakenException $e) {
                $form->get('userSaveDto')->get('phone')->addError(new FormError($e->getMessage()));
            } catch (UserEmailAlreadyTakenException $e) {
                $this->addFlash(
                    'notice',
                    'Аккаунт с такой почтой уже существует, привязать клиента к этому аккаунту?'
                );
                //todo редирект или что-то для того, чтобы акк привязать и подумать над привязкой
            }
        }

        return $this->render('organization/admin/employee/create.html.twig', [
            'form' => $form,
        ]);
    }
}
