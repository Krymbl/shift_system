<?php

declare(strict_types=1);

namespace App\Task\Service;

use App\Common\Trait\ChecklistSynchronizationTrait;
use App\Identity\Entity\User;
use App\Task\Dto\TaskChecklistItemSaveDto;
use App\Task\Entity\Task;
use App\Task\Entity\TaskChecklistItem;
use App\Task\Enum\TaskStatus;
use App\Task\Exception\Task\TaskChecklistConflictException;
use App\Task\Exception\TaskChecklistItem\TaskChecklistItemNotFoundException;
use App\Task\Exception\TaskChecklistItem\TaskChecklistItemUpdateNotAllowedException;
use App\Task\Repository\TaskChecklistItemRepository;
use Doctrine\DBAL\LockMode;

final readonly class TaskChecklistItemService
{
    /** @use ChecklistSynchronizationTrait<Task, TaskChecklistItem, TaskChecklistItemSaveDto> */
    use ChecklistSynchronizationTrait;

    public function __construct(
        private TaskChecklistItemRepository $repository,
    ) {
    }

    /** @param list<TaskChecklistItemSaveDto> $checklistItems */
    public function createAll(Task $task, array $checklistItems): void
    {
        $this->createChecklistItems($task, $checklistItems);
    }

    /**
     * @param list<TaskChecklistItemSaveDto> $checklistItems
     * @param list<string> $removedChecklistItemIds
     * @throws TaskChecklistConflictException
     */
    public function synchronize(Task $task, array $checklistItems, array $removedChecklistItemIds): void
    {
        $this->synchronizeChecklistItems(
            $task,
            $task->getTaskChecklistItems(),
            $checklistItems,
            $removedChecklistItemIds,
            TaskChecklistConflictException::class,
        );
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

    public function hasUncheckedItems(Task $task): bool
    {
        return $this->repository->count(['task' => $task, 'checkedAt' => null]) > 0;
    }

    /**
     * @throws TaskChecklistItemUpdateNotAllowedException
     * @throws TaskChecklistItemNotFoundException
     */
    public function setChecked(Task $task, int $itemId, User $user, bool $checked): void
    {
        $item = $this->repository->find($itemId, LockMode::PESSIMISTIC_WRITE);
        if ($item === null || $item->getTask()->getId() !== $task->getId()) {
            throw new TaskChecklistItemNotFoundException();
        }
        if ($task->getStatus() !== TaskStatus::IN_PROGRESS) {
            throw new TaskChecklistItemUpdateNotAllowedException('Менять отметки можно только у задачи в работе');
        }
        if ($checked && !$item->isChecked()) {
            $item->check($user);
        } elseif (!$checked) {
            $item->uncheck();
        }
    }

    public function delete(TaskChecklistItem $item): void
    {
        $this->repository->remove($item, flush: false);
    }
}
