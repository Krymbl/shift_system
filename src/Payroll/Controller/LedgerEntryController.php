<?php

declare(strict_types=1);

namespace App\Payroll\Controller;

use App\Identity\Entity\User;
use App\Organization\Exception\Employee\EmployeeNotFoundException;
use App\Organization\Service\EmployeeService;
use App\Payroll\Dto\Filter\LedgerEntryFilterDto;
use App\Payroll\Dto\LedgerEntrySaveDto;
use App\Payroll\Enum\LedgerEntryType;
use App\Payroll\Exception\LedgerEntryInvalidException;
use App\Payroll\Exception\LedgerEntryNotFoundException;
use App\Payroll\Form\Filter\LedgerEntryFilterType;
use App\Payroll\Form\LedgerEntrySaveType;
use App\Payroll\Service\LedgerEntryService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route(path: '/ledger-entry', name: 'ledger-entry_')]
final class LedgerEntryController extends AbstractController
{
    public function __construct(
        private readonly LedgerEntryService $service,
        private readonly EmployeeService $employeeService,
    ) {
    }

    /**
     * @throws LedgerEntryNotFoundException
     */
    #[Route(path: '/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, #[CurrentUser] User $user): Response
    {
        $ledger = $this->service->getByIdForUser($id, $user);

        return $this->render('payroll/ledger_entry/show.html.twig', [
            'ledger' => $ledger,
        ]);
    }

    /**
     * @throws EmployeeNotFoundException
     */
    #[Route(path: '/mine', name: 'mine', methods: ['GET'])]
    public function mine(Request $request, #[CurrentUser] User $user): Response
    {
        $filters = new LedgerEntryFilterDto();
        $form = $this->createForm(LedgerEntryFilterType::class, $filters);
        $form->handleRequest($request);

        $parameters = [
            'form' => $form,
            'balance' => $this->employeeService->getByUser($user)->getBalance(),
        ];
        if (!$form->isSubmitted() || $form->isValid()) {
            $parameters['page'] = $this->service->getPageByUser($user, $request->query->getInt('page', 1), $filters);
        }

        return $this->render('payroll/ledger_entry/list.html.twig', $parameters);
    }

    /**
     * @throws EmployeeNotFoundException
     */
    #[Route(path: '/create/payout', name: 'create_payout', methods: ['GET', 'POST'])]
    public function createPayout(Request $request, #[CurrentUser] User $user): Response
    {
        $dto = new LedgerEntrySaveDto();
        $dto->type = LedgerEntryType::PAYOUT;
        $employee = $this->employeeService->getByUser($user);
        if ($request->isMethod('GET') && $employee->getBalance() <= 0) {
            $this->addFlash('warning', 'Нет доступной суммы для выплаты');

            return $this->redirectToRoute('ledger-entry_mine');
        }
        $dto->employeeId = $employee->getId();

        $form = $this->createForm(LedgerEntrySaveType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                /** @noinspection PhpUnhandledExceptionInspection */
                $this->service->createManual($dto, $user);
                $this->addFlash('success', 'Выплата создана');

                return $this->redirectToRoute('ledger-entry_create_payout');
            } catch (LedgerEntryInvalidException $e) {
                $form->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('payroll/admin/ledger_entry/create.html.twig', [
            'form' => $form
        ]);
    }
}
