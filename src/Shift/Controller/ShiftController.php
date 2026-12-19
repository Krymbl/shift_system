<?php

declare(strict_types=1);

namespace App\Shift\Controller;

use App\Identity\Entity\User;
use App\Organization\Exception\ActiveWorkException;
use App\Organization\Exception\Department\DepartmentClosedException;
use App\Organization\Exception\Department\DepartmentNotFoundException;
use App\Organization\Exception\Employee\EmployeeFiredException;
use App\Organization\Exception\Employee\EmployeeNotFoundException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentEndedException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentNotFoundException;
use App\Organization\Exception\Location\LocationClosedException;
use App\Organization\Exception\Location\LocationNotFoundException;
use App\Organization\Exception\Position\PositionArchivedException;
use App\Organization\Exception\Position\PositionNotFoundException;
use App\Organization\Service\EmployeeAssignmentService;
use App\Payroll\Exception\LedgerEntryInvalidException;
use App\Payroll\Exception\LedgerEntryShiftAlreadyRecordedException;
use App\Shift\Entity\Shift;
use App\Shift\Enum\ShiftStatus;
use App\Shift\Exception\ShiftAlreadyExistsException;
use App\Shift\Exception\ShiftNotFoundException;
use App\Shift\Exception\ShiftStateException;
use App\Shift\Service\ShiftClosingService;
use App\Shift\Service\ShiftService;
use App\Shift\Voter\ShiftVoter;
use App\Task\Exception\Task\TaskTransitionNotAllowedException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

final class ShiftController extends AbstractController
{
    public function __construct(
        private readonly ShiftService $shiftService,
        private readonly EmployeeAssignmentService $assignmentService,
    ) {
    }

    #[Route(path: '/shifts', name: 'my_shifts', methods: ['GET'])]
    public function mine(#[CurrentUser] User $user): Response
    {
        $shifts = $this->shiftService->getAllByUser($user);
        $hasActiveShift = array_any(
            $shifts,
            static fn (Shift $shift): bool =>
                in_array($shift->getStatus(), [ShiftStatus::REQUESTED, ShiftStatus::OPEN], true)
        );

        return $this->render('shift/list.html.twig', [
            'shifts' => $shifts,
            'assignments' => $hasActiveShift ? [] : $this->assignmentService->getActiveByUser($user),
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
        path: '/shifts/assignments/{id}/request',
        name: 'shift_request',
        requirements: ['id' => '\d+'],
        methods: ['POST'],
    )]
    #[IsCsrfTokenValid(id: 'shift_request')]
    public function requestShift(int $id): Response
    {
        $assignment = $this->assignmentService->getById($id, false);
        $this->denyAccessUnlessGranted(ShiftVoter::REQUEST, $assignment);

        try {
            $this->shiftService->create($assignment);
            $this->addFlash('success', 'Заявка на смену подана');
        } catch (
            ShiftAlreadyExistsException
            | EmployeeAssignmentEndedException
            | ActiveWorkException
            | LocationClosedException
            | DepartmentClosedException
            | PositionArchivedException
            | EmployeeFiredException $e
        ) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('my_shifts');
    }

    /**
     * @throws AccessDeniedException
     * @throws ShiftNotFoundException
     */
    #[Route(path: '/shifts/{id}/withdraw', name: 'shift_withdraw', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(id: 'shift_withdraw')]
    public function withdraw(int $id): Response
    {
        try {
            $shift = $this->shiftService->getById($id);
            $this->denyAccessUnlessGranted(ShiftVoter::WITHDRAW, $shift);
            $this->shiftService->withdraw($id);
            $this->addFlash('success', 'Заявка отозвана');
        } catch (ShiftStateException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('my_shifts');
    }

    /** @throws TaskTransitionNotAllowedException */
    #[Route(path: '/admin/shifts', name: 'admin_shift_list', methods: ['GET'])]
    public function list(#[CurrentUser] User $user, ShiftClosingService $closing): Response
    {
        $locationIds = $this->assignmentService->getAccessibleLocationIds($user);
        $shifts = $this->shiftService->getAllByLocationIds($locationIds);

        return $this->render('shift/list.html.twig', [
            'shifts' => $shifts,
            'warnings' => $closing->getClosingWarnings($shifts),
            'admin' => true,
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws DepartmentNotFoundException
     * @throws EmployeeAssignmentNotFoundException
     * @throws EmployeeNotFoundException
     * @throws LocationNotFoundException
     * @throws PositionNotFoundException
     * @throws ShiftNotFoundException
     */
    #[Route(
        path: '/admin/shifts/{id}/approve',
        name: 'admin_shift_approve',
        requirements: ['id' => '\d+'],
        methods: ['POST'],
    )]
    #[IsCsrfTokenValid(id: 'shift_approve')]
    public function approve(int $id, #[CurrentUser] User $user): Response
    {
        $shift = $this->shiftService->getById($id);
        $this->denyAccessUnlessGranted(ShiftVoter::MANAGE, $shift);

        try {
            $this->shiftService->approve($id, $user);
            $this->addFlash('success', 'Смена открыта');
        } catch (
            ShiftStateException
            | EmployeeAssignmentEndedException
            | ActiveWorkException
            | LocationClosedException
            | DepartmentClosedException
            | PositionArchivedException
            | EmployeeFiredException $e
        ) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_shift_list');
    }

    /**
     * @throws AccessDeniedException
     * @throws ShiftNotFoundException
     */
    #[Route(
        path: '/admin/shifts/{id}/reject',
        name: 'admin_shift_reject',
        requirements: ['id' => '\d+'],
        methods: ['POST'],
    )]
    #[IsCsrfTokenValid(id: 'shift_reject')]
    public function reject(int $id, #[CurrentUser] User $user): Response
    {
        $shift = $this->shiftService->getById($id);
        $this->denyAccessUnlessGranted(ShiftVoter::MANAGE, $shift);

        try {
            $this->shiftService->reject($id, $user);
            $this->addFlash('success', 'Заявка отклонена');
        } catch (ShiftStateException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_shift_list');
    }

    /**
     * @throws AccessDeniedException
     * @throws EmployeeNotFoundException
     * @throws ShiftNotFoundException
     */
    #[Route(
        path: '/admin/shifts/{id}/close',
        name: 'admin_shift_close',
        requirements: ['id' => '\d+'],
        methods: ['POST'],
    )]
    #[IsCsrfTokenValid(id: 'shift_close')]
    public function close(
        int $id,
        #[CurrentUser] User $user,
        Request $request,
        ShiftClosingService $closing,
    ): Response {
        $shift = $this->shiftService->getById($id);
        $this->denyAccessUnlessGranted(ShiftVoter::MANAGE, $shift);

        try {
            $closing->close($id, $user, $request->request->getString('confirmed'));
            $this->addFlash('success', 'Смена закрыта');
        } catch (
            ShiftStateException
            | TaskTransitionNotAllowedException
            | LedgerEntryInvalidException
            | LedgerEntryShiftAlreadyRecordedException $e
        ) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_shift_list');
    }
}
