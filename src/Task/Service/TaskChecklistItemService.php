<?php

declare(strict_types=1);

namespace App\Task\Service;

use App\Task\Dto\TaskChecklistItemSaveDto;
use App\Task\Entity\Task;
use App\Task\Entity\TaskChecklistItem;
use App\Task\Repository\TaskChecklistItemRepository;

final readonly class TaskChecklistItemService
{
    public function __construct(private TaskChecklistItemRepository $repository)
    {
    }

    public function create(Task $task, TaskChecklistItemSaveDto $dto): TaskChecklistItem
    {
        $item = new TaskChecklistItem($dto->position, $dto->text, $task);
        $this->repository->save($item, flush: false);

        return $item;
    }

    public function update(TaskChecklistItem $item, TaskChecklistItemSaveDto $dto): void
    {
        $item->setPosition($dto->position);
        $item->setText($dto->text);
    }

    public function delete(TaskChecklistItem $item): void
    {
        $this->repository->remove($item, flush: false);
    }
}
