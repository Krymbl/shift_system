<?php

declare(strict_types=1);

namespace App\Task\Service;

use App\Identity\Entity\User;
use App\Task\Dto\TaskChecklistItemSaveDto;
use App\Task\Entity\Task;
use App\Task\Entity\TaskChecklistItem;
use App\Task\Enum\TaskStatus;
use App\Task\Exception\Task\TaskNotFoundException;
use App\Task\Exception\TaskChecklistItem\TaskChecklistItemNotFoundException;
use App\Task\Exception\TaskChecklistItem\TaskChecklistItemUpdateNotAllowedException;
use App\Task\Repository\TaskChecklistItemRepository;
use App\Task\Repository\TaskRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class TaskChecklistItemService
{
    public function __construct(
        private TaskChecklistItemRepository $repository,
        private TaskRepository $taskRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function create(Task $task, TaskChecklistItemSaveDto $dto, int $position): TaskChecklistItem
    {
        $item = new TaskChecklistItem($position, $dto->text, $task);
        $this->repository->save($item, flush: false);

        return $item;
    }

    public function update(TaskChecklistItem $item, TaskChecklistItemSaveDto $dto, int $position): void
    {
        $item->setPosition($position);
        if ($item->getText() !== $dto->text) {
            $item->uncheck();
            $item->setText($dto->text);
        }
    }

    public function check(int $taskId, int $itemId, User $user): void
    {
        $this->entityManager->wrapInTransaction(function () use ($taskId, $itemId, $user): void {
            $item = $this->getItemForMark($taskId, $itemId);
            if (!$item->isChecked()) {
                $item->check($user);
            }
        });
    }

    public function uncheck(int $taskId, int $itemId): void
    {
        $this->entityManager->wrapInTransaction(function () use ($taskId, $itemId): void {
            $this->getItemForMark($taskId, $itemId)->uncheck();
        });
    }

    /**
     * @throws TaskChecklistItemUpdateNotAllowedException
     * @throws TaskNotFoundException
     * @throws TaskChecklistItemNotFoundException
     */
    private function getItemForMark(int $taskId, int $itemId): TaskChecklistItem
    {
        $task = $this->taskRepository->find($taskId, LockMode::PESSIMISTIC_WRITE) ?? throw new TaskNotFoundException();
        $item = $this->repository->find($itemId, LockMode::PESSIMISTIC_WRITE);
        if ($item === null || $item->getTask()->getId() !== $taskId) {
            throw new TaskChecklistItemNotFoundException();
        }

        if ($task->getStatus() !== TaskStatus::IN_PROGRESS) {
            throw new TaskChecklistItemUpdateNotAllowedException('Менять отметки можно только у задачи в работе');
        }

        return $item;
    }

    public function delete(TaskChecklistItem $item): void
    {
        $this->repository->remove($item, flush: false);
    }
}
