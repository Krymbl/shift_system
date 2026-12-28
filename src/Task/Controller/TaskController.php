<?php

declare(strict_types=1);

namespace App\Task\Controller;

use App\Identity\Entity\User;
use App\Shift\Exception\ShiftNotFoundException;
use App\Shift\Exception\ShiftStateException;
use App\Task\Dto\Filter\TaskFilterDto;
use App\Task\Exception\TaskChecklistItem\TaskChecklistItemNotFoundException;
use App\Task\Exception\TaskChecklistItem\TaskChecklistItemUpdateNotAllowedException;
use App\Task\Exception\Task\TaskNotFoundException;
use App\Task\Exception\Task\TaskTransitionNotAllowedException;
use App\Task\Form\Filter\TaskFilterType;
use App\Task\Service\TaskService;
use App\Task\Service\TaskStatusChangeService;
use App\Task\Service\TaskTransitionService;
use App\Task\Voter\TaskVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class TaskController extends AbstractController
{
    public function __construct(
        private readonly TaskTransitionService $taskTransitionService,
        private readonly TaskService $service,
        private readonly TaskStatusChangeService $taskStatusChangeService,
    ) {
    }

    #[Route(path: '/task/mine', name: 'task_mine', methods: ['GET'])]
    public function mine(Request $request, #[CurrentUser] User $user): Response
    {
        $filters = new TaskFilterDto();
        $form = $this->createForm(TaskFilterType::class, $filters);
        $form->handleRequest($request);

        $parameters = ['form' => $form];
        if (!$form->isSubmitted() || $form->isValid()) {
            $page = $this->service->getPageByUser($user, $request->query->getInt('page', 1), $filters);
            $parameters['page'] = $page;
            $parameters['latest'] = $this->taskStatusChangeService->getLatestByTasks($page->getItems());
        }

        return $this->render('task/mine.html.twig', $parameters);
    }

    /**
     * @throws AccessDeniedException
     * @throws ShiftNotFoundException
     * @throws TaskNotFoundException
     */
    #[Route(
        path: '/task/{id}/{action}',
        name: 'task_change_status',
        requirements: ['id' => '\d+', 'action' => 'start|submit'],
        methods: ['POST'],
    )]
    public function changeStatus(int $id, string $action, #[CurrentUser] User $user, Request $request): Response
    {
        $tokenId = 'task_' . $action;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен');
        }

        $task = $this->service->getById($id);
        $this->denyAccessUnlessGranted(TaskVoter::EXECUTE, $task);
        $lastChangeId = $request->request->getInt('lastChangeId');

        try {
            match ($action) {
                'start' => $this->taskTransitionService->start($task, $user, $lastChangeId),
                'submit' => $this->taskTransitionService->submit($task, $user, $lastChangeId),
                default => throw $this->createNotFoundException('Неизвестное действие'),
            };
        } catch (ShiftStateException | TaskTransitionNotAllowedException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectAfterAction($request);
    }

    /**
     * @throws AccessDeniedException
     * @throws ShiftNotFoundException
     * @throws TaskChecklistItemNotFoundException
     * @throws TaskNotFoundException
     */
    #[Route(
        path: '/task/{id}/{action}',
        name: 'task_mark',
        requirements: ['id' => '\d+', 'action' => 'check|uncheck'],
        methods: ['POST'],
    )]
    public function markChecklistItem(int $id, string $action, #[CurrentUser] User $user, Request $request): Response
    {
        $tokenId = 'task_' . $action;

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Недействительный CSRF-токен');
        }

        $task = $this->service->getById($id);
        $this->denyAccessUnlessGranted(TaskVoter::EXECUTE, $task);

        try {
            $this->taskTransitionService->markChecklistItem(
                $task,
                $request->request->getInt('item'),
                $user,
                $action === 'check',
                $request->request->getInt('lastChangeId'),
            );
        } catch (
            ShiftStateException
            | TaskChecklistItemUpdateNotAllowedException
            | TaskTransitionNotAllowedException $e
        ) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectAfterAction($request);
    }

    //todo как-то глупо хранить чтоли путь назад
    private function redirectAfterAction(Request $request): Response
    {
        if ($request->query->getString('from') === 'home') {
            return $this->redirectToRoute('home', [], Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute('task_mine', [
            'page' => max(1, $request->query->getInt('page', 1)),
            'task_filter' => $request->query->all('task_filter'),
        ]);
    }
}
