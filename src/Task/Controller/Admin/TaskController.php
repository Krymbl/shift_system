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
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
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
    ) {
    }

    /**
     * @throws AccessDeniedException
     * @throws TaskNotFoundException
     */
    #[Route(path: '/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, TaskPolicy $policy): Response
    {
        $task = $this->service->getById($id, withChecklistItems: true);
        $this->denyAccessUnlessGranted(TaskVoter::MANAGE, $task);

        $shiftForm = null;
        if ($task->getStatus() === TaskStatus::NEW && $this->shiftService->hasOpenAtLocation($task->getLocation())) {
            $shiftForm = $this->createShiftForm($task->getLocation()->getId())->createView();
        }

        $changes = $this->taskStatusChangeService->getAllByTaskId($id);

        return $this->render('task/admin/task/show.html.twig', [
            'task' => $task,
            'changes' => $changes,
            'shiftForm' => $shiftForm,
            'canDelete' => $policy->canDelete($task, $changes),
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

        $parameters = ['form' => $form];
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
    public function create(
        Request $request,
        #[CurrentUser] User $user,
        LocationService $locationService,
    ): Response {
        $dto = new TaskSaveDto();
        $form = $this->createForm(TaskSaveType::class, $dto, [
            'location_ids' => $this->employeeAssignmentService->getAccessibleLocationIds($user),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $locationService->getById($dto->locationId));
                $task = $this->service->create($dto, $user);
                $this->addFlash('success', 'Задача создана');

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

        return $this->render('task/admin/task/create.html.twig', ['form' => $form]);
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

        return $this->render('task/admin/task/edit.html.twig', ['form' => $form]);
    }

    /**
     * @throws AccessDeniedException
     * @throws TaskNotFoundException
     */
    #[Route(path: '/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(id: 'task_delete')]
    public function delete(int $id): Response
    {
        $this->denyAccessUnlessGranted(TaskVoter::MANAGE, $this->service->getById($id));
        try {
            $this->service->delete($id);
            $this->addFlash('success', 'Задача удалена');

            return $this->redirectToRoute('admin_task_list');
        } catch (TaskDeletionNotAllowedException | TaskHasRelatedDataException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('admin_task_show', ['id' => $id]);
        }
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

        try {
            match ($action) {
                'assign' => $this->taskTransitionService->assign(
                    $id,
                    $this->getSubmittedShiftId($request, $task->getLocation()->getId()),
                    $user,
                    $lastChangeId,
                    $request->request->getBoolean('confirmed'),
                ),
                'accept' => $this->taskTransitionService->accept($task, $user, $lastChangeId),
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

    private function createShiftForm(int $locationId): FormInterface
    {
        return $this->formFactory->createNamed('shiftId', ShiftAutocompleteType::class, null, [
            'location_id' => $locationId,
            'csrf_protection' => false,
            'no_results_found_text' => 'Смены не найдены',
        ]);
    }
}
