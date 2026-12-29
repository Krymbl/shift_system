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
use App\Payroll\Dto\Filter\LedgerEntryFilterDto;
use App\Payroll\Dto\LedgerEntrySaveDto;
use App\Payroll\Enum\LedgerEntryType;
use App\Payroll\Exception\LedgerEntryCreationNotAllowedException;
use App\Payroll\Exception\LedgerEntryInvalidException;
use App\Payroll\Exception\LedgerEntryNotFoundException;
use App\Payroll\Form\Filter\CorrectionFilterType;
use App\Payroll\Form\Filter\LedgerEntryFilterType;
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

    #[Route(path: '/', name: 'list', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $filters = new LedgerEntryFilterDto();
        $form = $this->createForm(LedgerEntryFilterType::class, $filters, ['all_employees' => true]);
        $form->handleRequest($request);

        $parameters = ['form' => $form, 'allEmployees' => true];
        if (!$form->isSubmitted() || $form->isValid()) {
            $parameters['page'] = $this->service->getPage($request->query->getInt('page', 1), $filters);
        }

        return $this->render('payroll/ledger_entry/list.html.twig', $parameters);
    }

    /** @throws LedgerEntryNotFoundException */
    #[Route(path: '/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        return $this->render('payroll/ledger_entry/show.html.twig', [
            'ledger' => $this->service->getById($id),
            'allEmployees' => true,
        ]);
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
            $form = $this->formFactory->createNamed('employeeId', EmployeeAutocompleteType::class, null, [
                'actor' => $user,
                'method' => 'GET',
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

    private function chooseEntry(Request $request, Employee $employee): Response
    {
        $today = new \DateTimeImmutable('today');
        $form = $this->formFactory->createNamed('', CorrectionFilterType::class, [
            'date' => $today,
        ]);
        $form->handleRequest($request);

        $search = $form->get('entryId');
        $entryId = null;
        if ($search->getData() !== null) {
            try {
                $entryId = $this->entryId($search->getData());
            } catch (BadRequestHttpException $e) {
                $search->addError(new FormError($e->getMessage()));
            }
        }

        $day = $entryId === null ? $form->get('date')->getData() ?? $today : null;
        $parameters = [
            'employee' => $employee,
            'filter' => $form,
            'hasFilters' => $entryId !== null || $day != $today,
        ];
        if ($entryId !== null || !$form->isSubmitted() || $form->isValid()) {
            $parameters['page'] = $this->service->getPageByEmployee(
                $employee,
                $request->query->getInt('page', 1),
                $day,
                $entryId,
            );
        }

        return $this->render('payroll/admin/ledger_entry/choose_entry.html.twig', $parameters);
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
