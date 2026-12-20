<?php

declare(strict_types=1);

namespace App\Task\Controller;

use App\Identity\Entity\User;
use App\Shift\Exception\ShiftNotFoundException;
use App\Shift\Exception\ShiftStateException;
use App\Task\Entity\Task;
use App\Task\Exception\Task\TaskNotFoundException;
use App\Task\Exception\Task\TaskTransitionNotAllowedException;
use App\Task\Exception\TaskChecklistItem\TaskChecklistItemNotFoundException;
use App\Task\Exception\TaskChecklistItem\TaskChecklistItemUpdateNotAllowedException;
use App\Task\Voter\TaskVoter;
use App\Task\Service\TaskService;
use App\Task\Service\TaskStatusChangeService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class TaskActionController extends AbstractController
{
    public function __construct(
        private readonly TaskService $service,
        private readonly TaskStatusChangeService $history,
    ) {
    }

    #[Route(path: '/my/tasks', name: 'my_tasks', methods: ['GET'])]
    public function mine(#[CurrentUser] User $user): Response
    {
        $tasks = $this->service->getAllByUser($user);

        return $this->render('task/mine.html.twig', [
            'tasks' => $tasks,
            'latest' => $this->history->getLatestByTasks($tasks),
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws ShiftNotFoundException
     * @throws ShiftStateException
     * @throws TaskNotFoundException
     * @throws TaskTransitionNotAllowedException
     */
    #[Route(
        path: '/my/tasks/{id}/{action}',
        name: 'my_task_action',
        requirements: ['id' => '\d+', 'action' => 'start|submit'],
        methods: ['POST'],
    )]
    public function changeStatus(Task $task, string $action, #[CurrentUser] User $user, Request $request): Response
    {
        $tokenId = 'my_task_' . $action;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен');
        }

        $this->denyAccessUnlessGranted(TaskVoter::EXECUTE, $task);
        $lastChangeId = $request->request->getInt('lastChangeId');
        match ($action) {
            'start' => $this->service->start($task, $user, $lastChangeId),
            'submit' => $this->service->submit($task, $user, $lastChangeId),
            default => throw $this->createNotFoundException('Неизвестное действие'),
        };

        return $this->redirectToRoute('my_tasks');
    }

    /**
     * @throws AccessDeniedException
     * @throws ShiftNotFoundException
     * @throws ShiftStateException
     * @throws TaskChecklistItemNotFoundException
     * @throws TaskChecklistItemUpdateNotAllowedException
     * @throws TaskNotFoundException
     * @throws TaskTransitionNotAllowedException
     * todo переделать на аякс
     */
    #[Route(
        path: '/my/tasks/{id}/{action}',
        name: 'my_task_mark',
        requirements: ['id' => '\d+', 'action' => 'check|uncheck'],
        methods: ['POST'],
    )]
    public function markChecklistItem(int $id, string $action, #[CurrentUser] User $user, Request $request): Response
    {
        $tokenId = 'my_task_' . $action;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен');
        }

        $task = $this->service->getById($id);
        $this->denyAccessUnlessGranted(TaskVoter::EXECUTE, $task);
        $this->service->markChecklistItem(
            $task,
            $request->request->getInt('item'),
            $user,
            $action === 'check',
            $request->request->getInt('lastChangeId'),
        );

        return $this->redirectToRoute('my_tasks');
    }
}
