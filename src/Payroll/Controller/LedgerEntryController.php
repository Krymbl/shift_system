<?php

declare(strict_types=1);

namespace App\Payroll\Controller;

use App\Identity\Entity\User;
use App\Organization\Exception\Employee\EmployeeNotFoundException;
use App\Organization\Service\EmployeeService;
use App\Payroll\Dto\LedgerEntrySaveDto;
use App\Payroll\Enum\LedgerEntryType;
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
     * @throws EmployeeNotFoundException
     */
    #[Route(path: '/{id}', name: 'index', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function index(int $id, #[CurrentUser] User $user): Response
    {
        $ledger = $this->service->getById($id, $user);

        return $this->render('payroll/ledger-entry/index.html.twig', [
            'ledger' => $ledger,
        ]);
    }

    /**
     * @throws EmployeeNotFoundException
     */
    #[Route(path: '/mylist', name: 'my_list', methods: ['GET'])]
    public function myList(#[CurrentUser] User $user): Response
    {
        $ledgers = $this->service->getAllByUser($user);

        return $this->render('payroll/ledger-entry/list.html.twig', [
            'ledgers' => $ledgers,
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws EmployeeNotFoundException
     */
    #[Route(path: '/create/payout', name: 'create_payout', methods: ['GET', 'POST'])]
    public function createPayout(Request $request, #[CurrentUser] User $user): Response
    {
        $this->denyAccessUnlessGranted(LedgerEntryVoter::CREATE, LedgerEntryType::PAYOUT);
        $dto = new LedgerEntrySaveDto();
        $dto->type = LedgerEntryType::PAYOUT;
        $dto->employee = $this->employeeService->getByUserId($user->getId());

        $form = $this->createForm(LedgerEntrySaveType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                /** @noinspection PhpUnhandledExceptionInspection */
                $this->service->create($dto, $user);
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
