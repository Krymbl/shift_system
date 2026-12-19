<?php

declare(strict_types=1);

namespace App\Task\Service;

use App\Task\Dto\TaskStatusChangeSaveDto;
use App\Task\Entity\Task;
use App\Task\Entity\TaskStatusChange;
use App\Task\Enum\TaskStatus;
use App\Task\Exception\TaskStatusChange\TaskStatusChangeNotFoundException;
use App\Task\Exception\TaskStatusChange\TaskStatusChangeValidationException;
use App\Task\Repository\TaskStatusChangeRepository;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final readonly class TaskStatusChangeService
{
    public function __construct(
        private TaskStatusChangeRepository $repository,
        private ValidatorInterface $validator,
    ) {
    }

    /** @throws TaskStatusChangeValidationException */
    public function create(TaskStatusChangeSaveDto $dto, bool $flush = true): TaskStatusChange
    {
        $violations = $this->validator->validate($dto);

        if (count($violations) > 0) {
            $messages = [];

            foreach ($violations as $violation) {
                $messages[] = $violation->getMessage();
            }

            throw new TaskStatusChangeValidationException(implode('. ', $messages));
        }

        $change = new TaskStatusChange(
            task: $dto->task,
            toStatus: $dto->toStatus,
            fromStatus: $dto->fromStatus,
            changedBy: $dto->changedBy,
            comment: $dto->comment,
            shift: $dto->shift,
        );
        $this->repository->save($change, $flush);

        return $change;
    }

    public function wasAssigned(Task $task): bool
    {
        return $this->repository->count(['task' => $task, 'toStatus' => TaskStatus::ASSIGNED]) > 0;
    }

    /** @throws TaskStatusChangeNotFoundException */
    public function getById(int $id): TaskStatusChange
    {
        return $this->repository->find($id) ?? throw new TaskStatusChangeNotFoundException();
    }

    /** @return list<TaskStatusChange> */
    public function getAllByTaskId(int $taskId): array
    {
        return $this->repository->findAllByTaskId($taskId);
    }

    /** @return array<int, TaskStatusChange> */
    public function getLatestByTasks(array $tasks): array
    {
        return $this->repository->findLatestByTasks($tasks);
    }

    public function getLatestId(Task $task): ?int
    {
        return $this->repository->findLatestByTask($task)?->getId();
    }
}
