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
use App\Organization\Voter\LocationVoter;
use App\Organization\Service\EmployeeAssignmentService;
use App\Payroll\Exception\LedgerEntryInvalidException;
use App\Payroll\Exception\LedgerEntryTaskAlreadyRecordedException;
use App\Shift\Exception\ShiftNotFoundException;
use App\Shift\Exception\ShiftStateException;
use App\Shift\Service\ShiftService;
use App\Task\Dto\TaskSaveDto;
use App\Task\Enum\TaskStatus;
use App\Task\Exception\Task\TaskChecklistConflictException;
use App\Task\Exception\Task\TaskDeletionNotAllowedException;
use App\Task\Exception\Task\TaskHasRelatedDataException;
use App\Task\Exception\Task\TaskNotFoundException;
use App\Task\Exception\Task\TaskTransitionNotAllowedException;
use App\Task\Exception\Task\TaskUpdateNotAllowedException;
use App\Task\Exception\Task\TaskWorkOrderException;
use App\Task\Exception\TaskStatusChange\TaskStatusChangeValidationException;
use App\Task\Form\TaskSaveType;
use App\Task\Voter\TaskVoter;
use App\Task\Service\TaskService;
use App\Task\Service\TaskStatusChangeService;
use App\WorkOrder\Exception\WorkOrder\WorkOrderConflictException;
use App\WorkOrder\Exception\WorkOrder\WorkOrderNotFoundException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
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
        private readonly TaskService $service,
        private readonly TaskStatusChangeService $history,
        private readonly EmployeeAssignmentService $assignments,
        private readonly ShiftService $shifts,
    ) {
    }

    /**
     * @throws AccessDeniedException
     * @throws TaskNotFoundException
     */
    #[Route(path: '/{id}', name: 'index', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function index(int $id): Response
    {
        $task = $this->service->getById($id, withChecklistItems: true);
        $this->denyAccessUnlessGranted(TaskVoter::MANAGE, $task);

        return $this->render('task/admin/task/index.html.twig', [
            'task' => $task,
            'changes' => $this->history->getAllByTaskId($id),
            'shifts' => $task->getStatus() === TaskStatus::NEW
                ? $this->shifts->getOpenByLocation($task->getLocation())
                : [],
            'canDelete' => $this->isGranted(TaskVoter::DELETE, $task),
        ]);
    }

    #[Route(path: '/', name: 'list', methods: ['GET'])]
    public function list(#[CurrentUser] User $user): Response
    {
        $locationIds = $this->assignments->getAccessibleLocationIds($user);
        $tasks = $this->service->getAllByLocationIds($locationIds);

        return $this->render('task/admin/task/list.html.twig', [
            'tasks' => $tasks,
        ]);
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
        $dto = new TaskSaveDto();
        $form = $this->createForm(TaskSaveType::class, $dto, [
            'location_ids' => $this->assignments->getAccessibleLocationIds($user),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->denyAccessUnlessGranted(LocationVoter::MANAGE, $dto->location);
                $task = $this->service->create($dto, $user);
                $this->addFlash('success', 'Задача создана');

                return $this->redirectToRoute('admin_task_index', ['id' => $task->getId()]);
            } catch (ServiceTypeArchivedException $e) {
                $form->get('serviceType')->addError(new FormError($e->getMessage()));
            } catch (TaskWorkOrderException | WorkOrderConflictException $e) {
                $form->get('workOrder')->addError(new FormError($e->getMessage()));
            } catch (LocationClosedException $e) {
                $form->get('location')->addError(new FormError($e->getMessage()));
            } catch (PositionArchivedException $e) {
                $form->get('requiredPosition')->addError(new FormError($e->getMessage()));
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
            return $this->redirectToRoute('admin_task_index', ['id' => $id]);
        }
        $dto = TaskSaveDto::fromTask($task);
        $form = $this->createForm(TaskSaveType::class, $dto, [
            'is_create' => false,
            'editable_instructions' => $task->getStatus()->allowsFullEditing(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->service->update($task, $dto);
                $this->addFlash('success', 'Задача изменена');

                return $this->redirectToRoute('admin_task_index', ['id' => $id]);
            } catch (TaskUpdateNotAllowedException $e) {
                $form->addError(new FormError($e->getMessage()));
            } catch (TaskChecklistConflictException $e) {
                $form->get('checklistItems')->addError(new FormError($e->getMessage()));
            } catch (TaskWorkOrderException | WorkOrderConflictException $e) {
                $form->get('workOrder')->addError(new FormError($e->getMessage()));
            } catch (LocationClosedException $e) {
                $form->get('location')->addError(new FormError($e->getMessage()));
            } catch (PositionArchivedException $e) {
                $form->get('requiredPosition')->addError(new FormError($e->getMessage()));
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
        $this->denyAccessUnlessGranted(TaskVoter::DELETE, $this->service->getById($id));
        try {
            $this->service->delete($id);
            $this->addFlash('success', 'Задача удалена');

            return $this->redirectToRoute('admin_task_list');
        } catch (TaskDeletionNotAllowedException | TaskHasRelatedDataException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('admin_task_index', ['id' => $id]);
        }
    }

    /**
     * @throws AccessDeniedException
     * @throws LedgerEntryInvalidException
     * @throws LedgerEntryTaskAlreadyRecordedException
     * @throws LocationClosedException
     * @throws ShiftNotFoundException
     * @throws ShiftStateException
     * @throws TaskNotFoundException
     * @throws TaskStatusChangeValidationException
     * @throws TaskTransitionNotAllowedException
     * @throws TaskWorkOrderException
     * @throws WorkOrderConflictException
     */
    #[Route(
        path: '/{id}/{action}',
        name: 'action',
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

        match ($action) {
            'assign' => $this->service->assign(
                $task,
                $this->shifts->getById($request->request->getInt('shift')),
                $user,
                $lastChangeId,
                $request->request->getBoolean('confirmed'),
            ),
            'accept' => $this->service->accept($task, $user, $lastChangeId),
            'return' => $this->service->returnToWork($task, $user, $request->request->getString('comment'), $lastChangeId),
            'cancel' => $this->service->cancel($task, $user, $lastChangeId),
            'reopen' => $this->service->reopen($id, $user, $lastChangeId),
            default => throw $this->createNotFoundException('Неизвестное действие'),
        };

        return $this->redirectToRoute('admin_task_index', ['id' => $id]);
    }
}
