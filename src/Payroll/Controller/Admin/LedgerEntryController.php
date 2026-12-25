<?php

declare(strict_types=1);

namespace App\Payroll\Controller\Admin;

use App\Identity\Entity\User;
use App\Organization\Entity\Employee;
use App\Organization\Enum\Autocomplete\EmployeeSearchScope;
use App\Organization\Exception\Employee\EmployeeNotFoundException;
use App\Organization\Form\Autocomplete\EmployeeAutocompleteType;
use App\Organization\Service\EmployeeAssignmentService;
use App\Organization\Service\EmployeeService;
use App\Payroll\Dto\LedgerEntrySaveDto;
use App\Payroll\Enum\LedgerEntryType;
use App\Payroll\Exception\LedgerEntryCreationNotAllowedException;
use App\Payroll\Exception\LedgerEntryInvalidException;
use App\Payroll\Exception\LedgerEntryNotFoundException;
use App\Payroll\Form\LedgerEntrySaveType;
use App\Payroll\Service\LedgerEntryService;
use App\Payroll\Voter\LedgerEntryVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route(path: '/admin/ledger-entry', name: 'admin_ledger-entry_')]
final class LedgerEntryController extends AbstractController
{
    public function __construct(
        private readonly LedgerEntryService $service,
        private readonly EmployeeAssignmentService $employeeAssignmentService,
        private readonly EmployeeService $employeeService,
        private readonly FormFactoryInterface $formFactory,
    ) {
    }

    /**
     * @throws AccessDeniedException
     * @throws EmployeeNotFoundException
     * @throws LedgerEntryCreationNotAllowedException
     */
    #[Route(
        path: '/create/{mode}',
        name: 'create',
        requirements: ['mode' => 'bonus|penalty'],
        methods: ['GET', 'POST'],
    )]
    public function create(string $mode, Request $request, #[CurrentUser] User $user): Response
    {
        $this->denyAccessUnlessGranted(LedgerEntryVoter::MANAGE);
        $dto = new LedgerEntrySaveDto();
        $dto->type = LedgerEntryType::from($mode);

        return $this->handleForm($request, $user, $dto, $mode);
    }

    /**
     * @throws AccessDeniedException
     * @throws BadRequestHttpException
     * @throws EmployeeNotFoundException
     * @throws LedgerEntryCreationNotAllowedException
     * @throws LedgerEntryNotFoundException
     */
    #[Route(path: '/create/correction', name: 'create_correction', methods: ['GET', 'POST'])]
    public function createCorrection(Request $request, #[CurrentUser] User $user): Response
    {
        if (!$request->query->has('employeeId')) {
            $this->denyAccessUnlessGranted(LedgerEntryVoter::MANAGE);
            $form = $this->formFactory->createNamed('employeeId', EmployeeAutocompleteType::class, null, [
                'actor' => $user,
                'method' => 'GET',
                'csrf_protection' => false,
                'scope' => EmployeeSearchScope::PAYROLL,
                'location_ids' => $this->employeeAssignmentService->getAccessibleLocationIds($user),
            ]);

            return $this->render('payroll/admin/ledger_entry/choose_employee.html.twig', ['form' => $form]);
        }

        $employee = $this->employeeService->getById($request->query->getInt('employeeId'), withUser: true);
        $this->denyAccessUnlessGranted(LedgerEntryVoter::CREATE_FOR_EMPLOYEE, $employee);
        $correctionSource = $request->query->getString('correctionSource');
        if ($correctionSource === '') {
            return $this->chooseEntry($request, $employee);
        }

        $dto = new LedgerEntrySaveDto();
        $dto->employeeId = $employee->getId();
        if ($correctionSource !== 'manual') {
            $dto->correctedEntry = $this->service->getByIdForEmployee($this->entryId($correctionSource), $employee);
        }

        return $this->handleForm($request, $user, $dto, 'correction', $employee);
    }

    /**
     * @throws AccessDeniedException
     * @throws EmployeeNotFoundException
     * @throws LedgerEntryCreationNotAllowedException
     */
    private function handleForm(
        Request $request,
        User $user,
        LedgerEntrySaveDto $dto,
        string $mode,
        ?Employee $employee = null,
    ): Response {
        $options = ['mode' => $mode];
        if ($employee === null) {
            $options['actor'] = $user;
            $options['location_ids'] = $this->employeeAssignmentService->getAccessibleLocationIds($user);
        }

        $form = $this->createForm(LedgerEntrySaveType::class, $dto, $options);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($employee === null) {
                $employee = $this->employeeService->getById($dto->employeeId);
                $this->denyAccessUnlessGranted(LedgerEntryVoter::CREATE_FOR_EMPLOYEE, $employee);
            }

            try {
                $this->service->createManual($dto, $user);
                $this->addFlash('success', 'Запись создана');

                return $mode === 'correction'
                    ? $this->redirectToRoute('admin_ledger-entry_create_correction')
                    : $this->redirectToRoute('admin_ledger-entry_create', ['mode' => $mode]);
            } catch (LedgerEntryInvalidException $e) {
                $form->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('payroll/admin/ledger_entry/create.html.twig', [
            'form' => $form,
            'employee' => $employee,
            'mode' => $mode,
            'originalEntry' => $dto->correctedEntry,
        ]);
    }

    /** @throws BadRequestHttpException */
    private function chooseEntry(Request $request, Employee $employee): Response
    {
        $search = trim($request->query->getString('entryId'));
        $entryId = $search === '' ? null : $this->entryId($search);
        $day = null;
        if ($entryId === null) {
            $date = $request->query->getString('date');
            $date = $date === '' ? date('Y-m-d') : $date;
            $day = preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date)
                ? \DateTimeImmutable::createFromFormat('!Y-m-d', $date)
                : false;
            if (!$day || $day->format('Y-m-d') !== $date) {
                throw new BadRequestHttpException('Некорректная дата');
            }
        }

        $page = $this->service->getPageByEmployee(
            $employee,
            $request->query->getInt('page', 1),
            $day,
            $entryId,
        );

        return $this->render('payroll/admin/ledger_entry/choose_entry.html.twig', [
            'employee' => $employee,
            'page' => $page,
            'date' => $day?->format('Y-m-d'),
            'entryId' => $entryId,
        ]);
    }

    /** @throws BadRequestHttpException */
    private function entryId(string $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($id === false) {
            throw new BadRequestHttpException('Некорректный номер записи');
        }

        return $id;
    }
}
