<?php

declare(strict_types=1);

namespace App\Task\Service;

use App\Task\Dto\TaskStatusChangeSaveDto;
use App\Task\Entity\TaskStatusChange;
use App\Task\Exception\TaskStatusChange\TaskStatusChangeNotFoundException;
use App\Task\Repository\TaskStatusChangeRepository;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final readonly class TaskStatusChangeService
{
    public function __construct(
        private TaskStatusChangeRepository $repository,
        private ValidatorInterface $validator,
    )
    {
    }

    public function create(TaskStatusChangeSaveDto $dto): TaskStatusChange
    {
        $violations = $this->validator->validate($dto);

        $errors = [];
        foreach ($violations as $violation) {
            $field = $violation->getPropertyPath();
            $message = $violation->getMessage();

            $errors[$field][] = $message;
        }

        if (count($errors) > 0) {
            throw new TaskStatusChangeValidationException($errors);
        }
        // TODO: Вызывать из подписчика Workflow в транзакции задачи; сохранить автора, смену и комментарий.
        throw new \LogicException('TODO');
    }

    /** @throws TaskStatusChangeNotFoundException */
    public function getById(int $id): TaskStatusChange
    {
        return $this->repository->find($id) ?? throw new TaskStatusChangeNotFoundException();
    }

    /** @return list<TaskStatusChange> */
    public function getAllByTaskId(int $taskId): array
    {
        return $this->repository->findBy(['task' => $taskId], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }
}
