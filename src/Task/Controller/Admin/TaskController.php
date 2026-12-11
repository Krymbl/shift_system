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
use App\Task\Dto\TaskSaveDto;
use App\Task\Exception\Task\TaskChecklistConflictException;
use App\Task\Exception\Task\TaskDeletionNotAllowedException;
use App\Task\Exception\Task\TaskHasRelatedDataException;
use App\Task\Exception\Task\TaskWorkOrderException;
use App\Task\Exception\Task\TaskNotFoundException;
use App\Task\Exception\Task\TaskUpdateNotAllowedException;
use App\Task\Form\TaskSaveType;
use App\Task\Service\TaskService;
use App\WorkOrder\Exception\WorkOrder\WorkOrderNotFoundException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/admin/task', name: 'admin_task_')]
final class TaskController extends AbstractController
{
    public function __construct(private readonly TaskService $service)
    {
    }

    /**
     * @throws TaskNotFoundException
     */
    #[Route(path: '/{id}', name: 'index', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function index(int $id): Response
    {
        $task = $this->service->getById($id);

        return $this->render('task/admin/task/index.html.twig', [
            'task' => $task,
        ]);
    }

    #[Route(path: '/', name: 'list', methods: ['GET'])]
    public function list(): Response
    {
        $tasks = $this->service->getAll();

        return $this->render('task/admin/task/list.html.twig', [
            'tasks' => $tasks,
        ]);
    }

    /**
     * @throws ServiceTypeNotFoundException
     * @throws PositionNotFoundException
     * @throws WorkOrderNotFoundException
     * @throws LocationNotFoundException
     */
    #[Route('/create', name: 'create', methods: ['GET', 'POST'])]
    public function create(Request $request, #[CurrentUser] User $user): Response
    {
        $dto = new TaskSaveDto();
        $form = $this->createForm(TaskSaveType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $task = $this->service->create($dto, $user);
                $this->addFlash('success', 'Задача создана');

                return $this->redirectToRoute('admin_task_edit', ['id' => $task->getId()]);
            } catch (ServiceTypeArchivedException $e) {
                $form->get('serviceType')->addError(new FormError($e->getMessage()));
            } catch (TaskWorkOrderException $e) {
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
     * @throws PositionNotFoundException
     * @throws TaskNotFoundException
     * @throws ServiceTypeNotFoundException
     * @throws WorkOrderNotFoundException
     * @throws LocationNotFoundException
     */
    #[Route('/edit/{id}', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $task = $this->service->getById($id);
        $dto = TaskSaveDto::fromTask($task);
        $form = $this->createForm(TaskSaveType::class, $dto, [
            'is_create' => false,
            'disabled' => !$task->getStatus()->allowsEditing(),
            'editable_instructions' => $task->getStatus()->allowsFullEditing(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->service->update($id, $dto);
                $this->addFlash('success', 'Задача изменена');

                return $this->redirectToRoute('admin_task_edit', ['id' => $id]);
            } catch (TaskUpdateNotAllowedException $e) {
                $form->addError(new FormError($e->getMessage()));
            } catch (TaskChecklistConflictException $e) {
                $form->get('checklistItems')->addError(new FormError($e->getMessage()));
            } catch (TaskWorkOrderException $e) {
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
     * @throws TaskNotFoundException
     */
    #[Route('/delete/{id}', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid('task_delete')]
    public function delete(int $id): Response
    {
        try {
            $this->service->delete($id);
            $this->addFlash('success', 'Задача удалена');

            return $this->redirectToRoute('admin_task_create');
        } catch (TaskDeletionNotAllowedException|TaskHasRelatedDataException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('admin_task_edit', ['id' => $id]);
        }
    }
}
