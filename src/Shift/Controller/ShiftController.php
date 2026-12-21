<?php

declare(strict_types=1);

namespace App\Shift\Controller;

use App\Identity\Entity\User;
use App\Organization\Exception\Department\DepartmentClosedException;
use App\Organization\Exception\Department\DepartmentNotFoundException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentDateException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentEndedException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentNotFoundException;
use App\Organization\Exception\Employee\EmployeeFiredException;
use App\Organization\Exception\Employee\EmployeeNotFoundException;
use App\Organization\Exception\Location\LocationClosedException;
use App\Organization\Exception\Location\LocationNotFoundException;
use App\Organization\Exception\Position\PositionArchivedException;
use App\Organization\Exception\Position\PositionNotFoundException;
use App\Organization\Service\EmployeeAssignmentService;
use App\Payroll\Exception\LedgerEntryInvalidException;
use App\Payroll\Exception\LedgerEntryShiftAlreadyRecordedException;
use App\Shift\Entity\Shift;
use App\Shift\Exception\ShiftAlreadyExistsException;
use App\Shift\Exception\ShiftNotFoundException;
use App\Shift\Exception\ShiftStateException;
use App\Shift\Service\ShiftClosingService;
use App\Shift\Service\ShiftService;
use App\Shift\Voter\ShiftVoter;
use App\Task\Exception\TaskStatusChange\TaskStatusChangeValidationException;
use App\Task\Exception\Task\TaskTransitionNotAllowedException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route(path: '/shift', name: 'shift_')]
final class ShiftController extends AbstractController
{
    public function __construct(
        private readonly ShiftService $service,
        private readonly EmployeeAssignmentService $employeeAssignmentService,
    ) {
    }

    #[Route(path: '/mine', name: 'mine', methods: ['GET'])]
    public function mine(Request $request, #[CurrentUser] User $user): Response
    {
        return $this->render('shift/list.html.twig', [
            'page' => $this->service->getPageByUser($user, $request->query->getInt('page', 1)),
            'assignments' => $this->service->hasActiveForUser($user)
                ? []
                : $this->employeeAssignmentService->getActiveByUser($user),
            'admin' => false,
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
    #[Route(
        path: '/assignments/{id}/request',
        name: 'request',
        requirements: ['id' => '\d+'],
        methods: ['POST'],
    )]
    #[IsCsrfTokenValid(id: 'shift_request')]
    public function requestShift(int $id, Request $request): Response
    {
        $assignment = $this->employeeAssignmentService->getById($id, false);
        $this->denyAccessUnlessGranted(ShiftVoter::REQUEST, $assignment);

        try {
            $this->service->create($assignment);
            $this->addFlash('success', 'Заявка на смену подана');
        } catch (
            ShiftAlreadyExistsException
            | EmployeeAssignmentEndedException
            | EmployeeAssignmentDateException
            | LocationClosedException
            | DepartmentClosedException
            | PositionArchivedException
            | EmployeeFiredException $e
        ) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('shift_mine', ['page' => max(1, $request->query->getInt('page', 1))]);
    }

    /**
     * @throws AccessDeniedException
     * @throws ShiftNotFoundException
     */
    #[Route(path: '/{id}/withdraw', name: 'withdraw', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(id: 'withdraw')]
    public function withdraw(int $id, Request $request): Response
    {
        try {
            $shift = $this->service->getById($id);
            $this->denyAccessUnlessGranted(ShiftVoter::WITHDRAW, $shift);
            $this->service->withdraw($id);
            $this->addFlash('success', 'Заявка отозвана');
        } catch (ShiftStateException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('shift_mine', ['page' => max(1, $request->query->getInt('page', 1))]);
    }

    //todo добавить возможность закрыть заявку сотруднику на смену
}
