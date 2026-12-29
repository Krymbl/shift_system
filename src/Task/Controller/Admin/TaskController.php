<?php

declare(strict_types=1);

namespace App\Task\Controller\Admin;

use App\Catalog\Exception\ServiceType\ServiceTypeArchivedException;
use App\Catalog\Exception\ServiceType\ServiceTypeNotFoundException;
use App\Identity\Entity\User;
use App\Organization\Exception\Location\LocationClosedException;
use App\Organization\Exception\Location\LocationNotFoundException;
use App\Organization\Exception\Position\PositionArchivedException;
use App\Organization\Exception\Position\PositionNotFoundException;
use App\Organization\Service\EmployeeAssignmentService;
use App\Organization\Service\LocationService;
use App\Organization\Voter\LocationVoter;
use App\Payroll\Exception\LedgerEntryInvalidException;
use App\Payroll\Exception\LedgerEntryTaskAlreadyRecordedException;
use App\Shift\Exception\ShiftNotFoundException;
use App\Shift\Exception\ShiftStateException;
use App\Shift\Form\Autocomplete\ShiftAutocompleteType;
use App\Shift\Service\ShiftService;
use App\Task\Dto\Filter\TaskFilterDto;
use App\Task\Dto\TaskSaveDto;
use App\Task\Enum\TaskStatus;
use App\Task\Exception\Task\TaskChecklistConflictException;
use App\Task\Exception\Task\TaskDeletionNotAllowedException;
use App\Task\Exception\Task\TaskHasRelatedDataException;
use App\Task\Exception\Task\TaskNotFoundException;
use App\Task\Exception\Task\TaskTransitionNotAllowedException;
use App\Task\Exception\Task\TaskUpdateNotAllowedException;
use App\Task\Exception\Task\TaskWorkOrderException;
use App\Task\Form\Filter\TaskFilterType;
use App\Task\Form\TaskSaveType;
use App\Task\Security\TaskPolicy;
use App\Task\Service\TaskService;
use App\Task\Service\TaskStatusChangeService;
use App\Task\Service\TaskTransitionService;
use App\Task\Voter\TaskVoter;
use App\WorkOrder\Exception\WorkOrder\WorkOrderConflictException;
use App\WorkOrder\Exception\WorkOrder\WorkOrderNotFoundException;
use App\WorkOrder\Service\WorkOrderService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route(path: '/admin/task', name: 'admin_task_')]
final class TaskController extends AbstractController
{
    public function __construct(
        private readonly TaskTransitionService $taskTransitionService,
        private readonly TaskService $service,
        private readonly TaskStatusChangeService $taskStatusChangeService,
        private readonly EmployeeAssignmentService $employeeAssignmentService,
        private readonly ShiftService $shiftService,
        private readonly FormFactoryInterface $formFactory,
        #[Autowire(lazy: true)]
        private readonly TaskPolicy $policy,
        #[Autowire(lazy: true)]
        private readonly LocationService $locationService,
        #[Autowire(lazy: true)]
        private readonly WorkOrderService $workOrderService,
    ) {
    }

    /**
     * @throws AccessDeniedException
     * @throws TaskNotFoundException
     */
    #[Route(path: '/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, Request $request, #[CurrentUser] User $user): Response
    {
        $task = $this->service->getById($id, withChecklistItems: true);
        $this->denyAccessUnlessGranted(TaskVoter::MANAGE, $task);

        $shiftForm = null;
        if ($task->getStatus() === TaskStatus::NEW && $this->shiftService->hasOpenAtLocation($task->getLocation())) {
            $shiftForm = $this->createShiftForm(
                $task->getLocation()->getId(),
                $request->query->getInt('shiftId') ?: null,
            )->createView();
        }

        $changes = $this->taskStatusChangeService->getAllByTaskId($id);

        return $this->render('task/admin/task/show.html.twig', [
            'task' => $task,
            'changes' => $changes,
            'shiftForm' => $shiftForm,
            'selfAcceptance' => $task->getStatus() === TaskStatus::SUBMITTED
                && $this->policy->isPerformer($task, $user),
            'canDelete' => $this->policy->canDelete(
                $task,
                $this->taskStatusChangeService->wasAssigned($task, $changes),
            ),
            'canReopen' => $this->policy->canReopen($task),
        ]);
    }

    #[Route(path: '/', name: 'list', methods: ['GET'])]
    public function list(Request $request, #[CurrentUser] User $user): Response
    {
        $locationIds = $this->employeeAssignmentService->getAccessibleLocationIds($user);

        $filters = new TaskFilterDto();
        $form = $this->createForm(TaskFilterType::class, $filters, [
            'admin' => true,
            'location_ids' => $locationIds,
        ]);
        $form->handleRequest($request);

        $shiftId = $request->query->getString('from') === 'home' ? $request->query->getInt('shiftId') : 0;
        $parameters = [
            'form' => $form,
            'hasLocations' => $locationIds !== [],
            'assignmentShift' => $shiftId > 0
                ? $this->shiftService->getOpenForAssignment($shiftId, $locationIds)
                : null,
        ];
        if (!$form->isSubmitted() || $form->isValid()) {
            $parameters['page'] = $this->service->getPageByLocationIds(
                $locationIds,
                $request->query->getInt('page', 1),
                $filters
            );
        }

        return $this->render('task/admin/task/list.html.twig', $parameters);
    }

    /**
     * @throws AccessDeniedException
     * @throws LocationNotFoundException
     * @throws PositionNotFoundException
     * @throws ServiceTypeNotFoundException
     * @throws WorkOrderNotFoundException
     */
    #[Route(path: '/create', name: 'create', methods: ['GET', 'POST'])]
    public function create(Request $request, #[CurrentUser] User $user): Response
    {
        $locationIds = $this->employeeAssignmentService->getAccessibleLocationIds($user);
        $dto = new TaskSaveDto();
        if ($request->query->has('workOrderId')) {
            $order = $this->workOrderService->getOpenById($request->query->getInt('workOrderId'), $locationIds);
            $dto->workOrderId = $order->getId();
            $dto->locationId = $order->getLocation()->getId();
        } elseif ($request->isMethod('GET') && $request->query->has('locationId')) {
            $dto->locationId = $request->query->getInt('locationId');
            if (!isset($this->locationService->getOpenNamesByLocationIds($locationIds)[$dto->locationId])) {
                throw $this->createAccessDeniedException('Точка недоступна');
            }
        }

        $form = $this->createForm(TaskSaveType::class, $dto, ['location_ids' => $locationIds]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->denyAccessUnlessGranted(
                    LocationVoter::MANAGE,
                    $this->locationService->getById($dto->locationId),
                );
                $task = $this->service->create($dto, $user);
                $this->addFlash('success', 'Задача создана');

                if ($request->query->has('workOrderId')) {
                    return $this->redirectToRoute('admin_work-order_show', [
                        'id' => $dto->workOrderId,
                        'origin' => $request->query->all('origin'),
                    ]);
                }

                return $this->redirectToRoute('admin_task_show', ['id' => $task->getId()]);
            } catch (ServiceTypeArchivedException $e) {
                $form->get('serviceTypeId')->addError(new FormError($e->getMessage()));
            } catch (TaskWorkOrderException | WorkOrderConflictException $e) {
                $form->get('workOrderId')->addError(new FormError($e->getMessage()));
            } catch (LocationClosedException $e) {
                $form->get('locationId')->addError(new FormError($e->getMessage()));
            } catch (PositionArchivedException $e) {
                $form->get('requiredPositionId')->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('task/admin/task/create.html.twig', [
            'form' => $form,
            'returnOrderId' => $request->query->has('workOrderId') ? $dto->workOrderId : null,
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws PositionNotFoundException
     * @throws TaskNotFoundException
     */
    #[Route(path: '/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $task = $this->service->getById($id, withChecklistItems: true);
        $this->denyAccessUnlessGranted(TaskVoter::MANAGE, $task);
        $orderId = $request->query->getString('from') === 'order' ? $task->getWorkOrder()?->getId() : null;
        if (!$task->getStatus()->allowsEditing()) {
            return $this->redirectToRoute('admin_task_show', ['id' => $id]);
        }

        $editable = $task->getStatus()->allowsFullEditing();
        if ($request->isMethod('GET') && $editable && $task->getRequiredPosition()?->isArchived()) {
            $this->addFlash('warning', 'Должность в архиве. Выберите другую или очистите поле');
        }

        $dto = TaskSaveDto::fromTask($task);
        $form = $this->createForm(TaskSaveType::class, $dto, [
            'mode' => 'edit',
            'editable_instructions' => $editable,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->service->update($task, $dto);
                $this->addFlash('success', 'Задача изменена');
                if ($orderId !== null) {
                    return $this->redirectToRoute('admin_work-order_show', [
                        'id' => $orderId,
                        'origin' => $request->query->all('origin'),
                    ]);
                }

                return $this->redirectToRoute('admin_task_show', ['id' => $id]);
            } catch (TaskUpdateNotAllowedException $e) {
                $form->addError(new FormError($e->getMessage()));
            } catch (TaskChecklistConflictException $e) {
                $form->get('checklistItems')->addError(new FormError($e->getMessage()));
            } catch (TaskWorkOrderException | WorkOrderConflictException $e) {
                $form->get('workOrderId')->addError(new FormError($e->getMessage()));
            } catch (LocationClosedException $e) {
                $form->get('locationName')->addError(new FormError($e->getMessage()));
            } catch (PositionArchivedException $e) {
                $form->get('requiredPositionId')->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('task/admin/task/edit.html.twig', [
            'form' => $form,
            'returnOrderId' => $orderId,
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws TaskNotFoundException
     */
    #[Route(path: '/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(id: 'task_delete')]
    public function delete(int $id, Request $request): Response
    {
        $task = $this->service->getById($id);
        $this->denyAccessUnlessGranted(TaskVoter::MANAGE, $task);
        $orderId = $request->query->getString('from') === 'order' ? $task->getWorkOrder()?->getId() : null;
        try {
            $this->service->delete($id, $request->request->getInt('lastChangeId'));
            $this->addFlash('success', 'Задача удалена');
        } catch (TaskDeletionNotAllowedException | TaskHasRelatedDataException | WorkOrderConflictException $e) {
            $this->addFlash('error', $e->getMessage());
            if ($orderId === null) {
                return $this->redirectToRoute('admin_task_show', ['id' => $id]);
            }
        }

        return $orderId === null
            ? $this->redirectToRoute('admin_task_list')
            : $this->redirectToRoute('admin_work-order_show', [
                'id' => $orderId,
                'origin' => $request->query->all('origin'),
            ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws ShiftNotFoundException
     * @throws TaskNotFoundException
     */
    #[Route(
        path: '/{id}/{action}',
        name: 'change_status',
        requirements: ['id' => '\d+', 'action' => 'assign|accept|return|cancel|reopen'],
        methods: ['POST'],
    )]
    public function changeStatus(int $id, string $action, #[CurrentUser] User $user, Request $request): Response
    {
        $tokenId = 'admin_task_' . $action;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен');
        }

        $task = $this->service->getById($id);
        $this->denyAccessUnlessGranted(TaskVoter::MANAGE, $task);
        $lastChangeId = $request->request->getInt('lastChangeId');
        $orderId = $request->query->getString('from') === 'order' ? $task->getWorkOrder()?->getId() : null;
        $fromHome = $request->query->getString('from') === 'home';
        $boardPage = $fromHome ? max(1, $request->query->getInt('boardPage', 1)) : null;
        $shiftId = null;

        try {
            if ($action === 'assign') {
                $shiftId = $this->getSubmittedShiftId($request, $task->getLocation()->getId());
            }

            match ($action) {
                'assign' => $this->taskTransitionService->assign(
                    $id,
                    $shiftId,
                    $user,
                    $lastChangeId,
                    $request->request->getBoolean('confirmed'),
                ),
                'accept' => $this->taskTransitionService->accept(
                    $task,
                    $user,
                    $lastChangeId,
                    $request->request->getString('confirmSelfAcceptance') === '1',
                ),
                'return' => $this->taskTransitionService->returnToWork(
                    $task,
                    $user,
                    $request->request->getString('comment'),
                    $lastChangeId,
                ),
                'cancel' => $this->taskTransitionService->cancel($task, $user, $lastChangeId),
                'reopen' => $this->taskTransitionService->reopen($id, $user, $lastChangeId),
                default => throw $this->createNotFoundException('Неизвестное действие'),
            };
        } catch (
            LedgerEntryInvalidException
            | LedgerEntryTaskAlreadyRecordedException
            | LocationClosedException
            | ShiftStateException
            | TaskTransitionNotAllowedException
            | TaskWorkOrderException
            | WorkOrderConflictException $e
        ) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('admin_task_show', [
                'id' => $id,
                'from' => $orderId !== null ? 'order' : ($fromHome ? 'home' : null),
                'origin' => $request->query->all('origin'),
                'boardPage' => $boardPage,
                'shiftId' => $shiftId,
            ]);
        }

        if ($orderId !== null) {
            return $this->redirectToRoute('admin_work-order_show', [
                'id' => $orderId,
                'origin' => $request->query->all('origin'),
            ]);
        }
        if ($fromHome) {
            return $this->redirectToRoute('home', [
                'page' => $boardPage,
                'locationId' => $task->getLocation()->getId(),
            ]);
        }

        return $this->redirectToRoute('admin_task_show', ['id' => $id]);
    }

    /** @throws TaskTransitionNotAllowedException */
    private function getSubmittedShiftId(Request $request, int $locationId): int
    {
        $form = $this->createShiftForm($locationId);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid() || $form->getData() === null) {
            throw new TaskTransitionNotAllowedException('Выберите открытую смену этой точки');
        }

        return $form->getData();
    }

    private function createShiftForm(int $locationId, ?int $shiftId = null): FormInterface
    {
        return $this->formFactory->createNamed('shiftId', ShiftAutocompleteType::class, $shiftId, [
            'location_id' => $locationId,
            'no_results_found_text' => 'Смены не найдены',
        ]);
    }
}
