<?php

declare(strict_types=1);

namespace App\Shift\Controller\Admin;

use App\Identity\Entity\User;
use App\Organization\Exception\Department\DepartmentClosedException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentEndedException;
use App\Organization\Exception\Employee\EmployeeFiredException;
use App\Organization\Exception\Location\LocationClosedException;
use App\Organization\Exception\Position\PositionArchivedException;
use App\Organization\Service\EmployeeAssignmentService;
use App\Payroll\Exception\LedgerEntryInvalidException;
use App\Payroll\Exception\LedgerEntryShiftAlreadyRecordedException;
use App\Shift\Dto\Filter\ShiftFilterDto;
use App\Shift\Exception\ShiftNotFoundException;
use App\Shift\Exception\ShiftStateException;
use App\Shift\Form\Filter\ShiftFilterType;
use App\Shift\Service\ShiftClosingService;
use App\Shift\Service\ShiftService;
use App\Shift\Voter\ShiftVoter;
use App\Task\Exception\Task\TaskTransitionNotAllowedException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route(path: '/admin/shift', name: 'admin_shift_')]

final class ShiftController extends AbstractController
{
    public function __construct(
        private readonly ShiftService $service,
        private readonly EmployeeAssignmentService $employeeAssignmentService,
        #[Autowire(lazy: true)]
        private readonly ShiftClosingService $shiftClosingService,
    ) {
    }

    /** @throws TaskTransitionNotAllowedException */
    #[Route(path: '/', name: 'list', methods: ['GET'])]
    public function list(Request $request, #[CurrentUser] User $user): Response
    {
        $locationIds = $this->employeeAssignmentService->getAccessibleLocationIds($user);

        $filters = new ShiftFilterDto();
        $form = $this->createForm(ShiftFilterType::class, $filters, [
            'admin' => true,
            'location_ids' => $locationIds,
        ]);
        $form->handleRequest($request);

        $parameters = ['form' => $form, 'admin' => true, 'hasLocations' => $locationIds !== []];
        if (!$form->isSubmitted() || $form->isValid()) {
            $page = $this->service->getPageByLocationIds($locationIds, $request->query->getInt('page', 1), $filters);
            $parameters['page'] = $page;
            $parameters['warnings'] = $this->shiftClosingService->getClosingWarnings($page->getItems());
        }

        return $this->render('shift/list.html.twig', $parameters);
    }

    /**
     * @throws AccessDeniedException
     * @throws ShiftNotFoundException
     */
    #[Route(
        path: '/{id}/approve',
        name: 'approve',
        requirements: ['id' => '\d+'],
        methods: ['POST'],
    )]
    #[IsCsrfTokenValid(id: 'shift_approve')]
    public function approve(int $id, #[CurrentUser] User $user, Request $request): Response
    {
        $this->denyAccessUnlessGranted(ShiftVoter::MANAGE, $this->service->getById($id));

        try {
            $this->service->approve($id, $user, $request->request->getString('confirmedRate'));
            $this->addFlash('success', 'Смена открыта');
        } catch (
            ShiftStateException
            | EmployeeAssignmentEndedException
            | LocationClosedException
            | DepartmentClosedException
            | PositionArchivedException
            | EmployeeFiredException $e
        ) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectAfterAction($request);
    }

    /**
     * @throws AccessDeniedException
     * @throws ShiftNotFoundException
     */
    #[Route(
        path: '/{id}/reject',
        name: 'reject',
        requirements: ['id' => '\d+'],
        methods: ['POST'],
    )]
    #[IsCsrfTokenValid(id: 'shift_reject')]
    public function reject(int $id, #[CurrentUser] User $user, Request $request): Response
    {
        $this->denyAccessUnlessGranted(ShiftVoter::MANAGE, $this->service->getById($id));

        try {
            $this->service->reject($id, $user);
            $this->addFlash('success', 'Заявка отклонена');
        } catch (ShiftStateException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectAfterAction($request);
    }

    /**
     * @throws AccessDeniedException
     * @throws ShiftNotFoundException
     */
    #[Route(
        path: '/{id}/close',
        name: 'close',
        requirements: ['id' => '\d+'],
        methods: ['POST'],
    )]
    #[IsCsrfTokenValid(id: 'shift_close')]
    public function close(int $id, #[CurrentUser] User $user, Request $request): Response
    {
        $this->denyAccessUnlessGranted(ShiftVoter::MANAGE, $this->service->getById($id));

        try {
            $this->shiftClosingService->close($id, $user, $request->request->getString('confirmed'));
            $this->addFlash('success', 'Смена закрыта');
        } catch (
            ShiftStateException
            | LedgerEntryInvalidException
            | LedgerEntryShiftAlreadyRecordedException
            | TaskTransitionNotAllowedException $e
        ) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectAfterAction($request);
    }

    private function redirectAfterAction(Request $request): Response
    {
        if ($request->query->getString('from') === 'home') {
            return $this->redirectToRoute('home', [
                'locationId' => $request->query->getInt('locationId'),
                'page' => max(1, $request->query->getInt('boardPage', 1)),
            ], Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute('admin_shift_list', [
            'page' => max(1, $request->query->getInt('page', 1)),
            'shift_filter' => $request->query->all('shift_filter'),
        ]);
    }
}
