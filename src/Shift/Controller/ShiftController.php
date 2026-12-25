<?php

declare(strict_types=1);

namespace App\Shift\Controller;

use App\Identity\Entity\User;
use App\Organization\Exception\Department\DepartmentClosedException;
use App\Organization\Exception\Department\DepartmentNotFoundException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentEndedException;
use App\Organization\Exception\EmployeeAssignment\EmployeeAssignmentNotFoundException;
use App\Organization\Exception\Employee\EmployeeFiredException;
use App\Organization\Exception\Employee\EmployeeNotFoundException;
use App\Organization\Exception\Location\LocationClosedException;
use App\Organization\Exception\Location\LocationNotFoundException;
use App\Organization\Exception\Position\PositionArchivedException;
use App\Organization\Exception\Position\PositionNotFoundException;
use App\Organization\Service\EmployeeAssignmentService;
use App\Shift\Dto\Filter\ShiftFilterDto;
use App\Shift\Entity\Shift;
use App\Shift\Exception\ShiftAlreadyExistsException;
use App\Shift\Exception\ShiftNotFoundException;
use App\Shift\Exception\ShiftStateException;
use App\Shift\Form\Filter\ShiftFilterType;
use App\Shift\Service\ShiftService;
use App\Shift\Voter\ShiftVoter;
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
        $filters = new ShiftFilterDto();
        $form = $this->createForm(ShiftFilterType::class, $filters);
        $form->handleRequest($request);

        $parameters = ['form' => $form, 'admin' => false];
        if (!$form->isSubmitted() || $form->isValid()) {
            $parameters['page'] = $this->service->getPageByUser($user, $request->query->getInt('page', 1), $filters);
            $parameters['assignments'] = $this->service->hasActiveForUser($user)
                ? []
                : $this->employeeAssignmentService->getActiveByUser($user);
        }

        return $this->render('shift/list.html.twig', $parameters);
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
        $page = max(1, $request->query->getInt('page', 1));
        $filters = $request->query->all('shift_filter');
        $assignment = $this->employeeAssignmentService->getById($id);
        $this->denyAccessUnlessGranted(ShiftVoter::REQUEST, $assignment);

        try {
            $this->service->create($assignment);
            $this->addFlash('success', 'Заявка на смену подана');
        } catch (
            ShiftAlreadyExistsException
            | EmployeeAssignmentEndedException
            | LocationClosedException
            | DepartmentClosedException
            | PositionArchivedException
            | EmployeeFiredException $e
        ) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('shift_mine', [
            'page' => $page,
            'shift_filter' => $filters,
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws ShiftNotFoundException
     */
    #[Route(path: '/{id}/withdraw', name: 'withdraw', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(id: 'withdraw')]
    public function withdraw(int $id, Request $request): Response
    {
        $page = max(1, $request->query->getInt('page', 1));
        $filters = $request->query->all('shift_filter');

        try {
            $shift = $this->service->getById($id);
            $this->denyAccessUnlessGranted(ShiftVoter::WITHDRAW, $shift);
            $this->service->withdraw($id);
            $this->addFlash('success', 'Заявка отозвана');
        } catch (ShiftStateException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('shift_mine', [
            'page' => $page,
            'shift_filter' => $filters,
        ]);
    }

    //todo добавить возможность закрыть заявку сотруднику на смену
}
