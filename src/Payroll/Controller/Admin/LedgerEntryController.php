<?php

declare(strict_types=1);

namespace App\Payroll\Controller\Admin;

use App\Identity\Entity\User;
use App\Organization\Exception\Employee\EmployeeNotFoundException;
use App\Organization\Service\EmployeeAssignmentService;
use App\Organization\Service\EmployeeService;
use App\Payroll\Dto\LedgerEntrySaveDto;
use App\Payroll\Enum\LedgerEntryType;
use App\Payroll\Exception\LedgerEntryCreationNotAllowedException;
use App\Payroll\Exception\LedgerEntryInvalidException;
use App\Payroll\Exception\LedgerEntryNotFoundException;
use App\Payroll\Form\LedgerEntrySaveType;
use App\Payroll\Voter\LedgerEntryVoter;
use App\Payroll\Service\LedgerEntryService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route(path: '/admin/ledger-entry', name: 'admin_ledger-entry_')]
final class LedgerEntryController extends AbstractController
{
    public function __construct(
        private readonly LedgerEntryService $service,
        private readonly EmployeeAssignmentService $assignments,
        private readonly EmployeeService $employeeService,
    ) {
    }

    /**
     * @throws AccessDeniedException
     * @throws EmployeeNotFoundException
     * @throws LedgerEntryCreationNotAllowedException
     * @throws LedgerEntryNotFoundException
     */
    #[Route(
        path: '/create/{mode}',
        name: 'create',
        requirements: ['mode' => 'correction|bonus|penalty'],
        methods: ['GET', 'POST']
    )]
    public function create(string $mode, Request $request, #[CurrentUser] User $user): Response
    {
        $this->denyAccessUnlessGranted(LedgerEntryVoter::MANAGE);
        $dto = new LedgerEntrySaveDto();
        $dto->type = match ($mode) {
            'correction' => null,
            'bonus' => LedgerEntryType::BONUS,
            'penalty' => LedgerEntryType::PENALTY,
            default => throw $this->createNotFoundException('Неизвестное действие'),
        };

        $options = ['mode' => $mode];
        if ($mode === 'correction' && $request->query->has('employeeId')) {
            $employee = $this->employeeService->getById($request->query->getInt('employeeId'));
            $this->denyAccessUnlessGranted(LedgerEntryVoter::CREATE_FOR_EMPLOYEE, $employee);
            $dto->employee = $employee;
        } else {
            $locationIds = $this->assignments->getAccessibleLocationIds($user);
            $employees = $this->employeeService->getAllByLocationIds($locationIds);
            if ($mode === 'correction') {
                return $this->render('payroll/admin/ledger_entry/choose_employee.html.twig', [
                    'employees' => $employees,
                ]);
            }

            $options['employees'] = $employees;
        }

        $form = $this->createForm(LedgerEntrySaveType::class, $dto, $options);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->denyAccessUnlessGranted(LedgerEntryVoter::CREATE, $dto->type);
                /** @noinspection PhpUnhandledExceptionInspection */
                $this->service->create($dto, $user);
                $this->addFlash('success', 'Запись создана');

                return $this->redirectToRoute('admin_ledger-entry_create', ['mode' => $mode]);
            } catch (LedgerEntryInvalidException $e) {
                $form->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('payroll/admin/ledger_entry/create.html.twig', [
            'form' => $form,
            'employee' => $dto->employee,
            'mode' => $mode
        ]);
    }
}
