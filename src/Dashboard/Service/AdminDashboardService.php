<?php

declare(strict_types=1);

namespace App\Dashboard\Service;

use App\Identity\Entity\User;
use App\Organization\Service\EmployeeAssignmentService;
use App\Organization\Service\LocationService;
use App\Shift\Dto\Filter\ShiftFilterDto;
use App\Shift\Enum\ShiftStatus;
use App\Shift\Service\ShiftService;
use App\Task\Enum\TaskStatus;
use App\Task\Exception\Task\TaskTransitionNotAllowedException;
use App\Task\Service\TaskService;
use App\Task\Service\TaskStatusChangeService;
use App\WorkOrder\Service\WorkOrderService;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final readonly class AdminDashboardService
{
    private const int PREVIEW_LIMIT = 5;
    private const int ORDER_PREVIEW_LIMIT = 3;

    public function __construct(
        private EmployeeAssignmentService $assignmentService,
        private LocationService $locationService,
        private ShiftService $shiftService,
        private TaskService $taskService,
        private TaskStatusChangeService $taskStatusChangeService,
        private WorkOrderService $workOrderService,
        private RequestStack $requestStack,
    ) {
    }

    /**
     * @throws AccessDeniedException
     * @throws TaskTransitionNotAllowedException
     */
    public function getData(User $user, ?int $locationId, int $page): array
    {
        $ids = $this->assignmentService->getAccessibleLocationIds($user);
        $locations = $this->locationService->getOpenNamesByLocationIds($ids);
        if ($locationId !== null && !isset($locations[$locationId])) {
            throw new AccessDeniedException('Точка недоступна');
        }

        $session = $this->requestStack->getSession();
        $key = 'dashboard_location_' . $user->getId();
        if ($locations === []) {
            $session->remove($key);

            return ['locations' => []];
        }

        $saved = $session->get($key);
        $locationId ??= $saved !== null && isset($locations[$saved]) ? $saved : array_key_first($locations);
        if ($saved !== $locationId) {
            $session->set($key, $locationId);
        }

        $filter = new ShiftFilterDto();
        $filter->status = ShiftStatus::OPEN;
        $filter->sort = ['openedAt' => 'DESC'];
        $open = $this->shiftService->getPageByLocationIds([$locationId], $page, $filter);
        $filter->status = ShiftStatus::REQUESTED;
        $filter->sort = ['createdAt' => 'DESC'];
        $requests = $this->shiftService->getPageByLocationIds([$locationId], 1, $filter);

        $shifts = $open->getItems();
        $tasks = $this->taskService->getUnfinishedGroupedByShift($shifts, withWorkOrder: true);
        $accepted = $this->taskService->countAcceptedByShifts($shifts);
        $board = [];
        foreach ($shifts as $shift) {
            $shiftTasks = $tasks[$shift->getId()] ?? [];
            $counts = [];
            foreach ($shiftTasks as $task) {
                $status = $task->getStatus()->value;
                $counts[$status] = ($counts[$status] ?? 0) + 1;
            }

            $assigned = $counts[TaskStatus::ASSIGNED->value] ?? 0;
            $inProgress = $counts[TaskStatus::IN_PROGRESS->value] ?? 0;
            $board[] = [
                'shift' => $shift,
                'tasks' => $shiftTasks,
                'assigned' => $assigned,
                'inProgress' => $inProgress,
                'submitted' => $counts[TaskStatus::SUBMITTED->value] ?? 0,
                'accepted' => $accepted[$shift->getId()] ?? 0,
                'free' => $assigned === 0 && $inProgress === 0,
            ];
        }

        $submitted = $this->taskService->getDashboardPage($locationId, TaskStatus::SUBMITTED, self::PREVIEW_LIMIT);

        return [
            'locations' => $locations,
            'locationId' => $locationId,
            'open' => $open,
            ...$this->workOrderService->getBoardOrders($locationId, self::ORDER_PREVIEW_LIMIT),
            'board' => $board,
            'freeCount' => $open->hasToPaginate()
                ? $this->shiftService->countFreeAtLocation($locationId)
                : count(array_filter($board, static fn (array $row): bool => $row['free'])),
            'requestCount' => $requests->getTotalCount(),
            'requests' => array_slice($requests->getItems(), 0, self::PREVIEW_LIMIT),
            'unassigned' => $this->taskService->getDashboardPage($locationId, TaskStatus::NEW, self::PREVIEW_LIMIT),
            'submitted' => $submitted,
            'latest' => $this->taskStatusChangeService->getLatestByTasks($submitted->getItems()),
        ];
    }
}
