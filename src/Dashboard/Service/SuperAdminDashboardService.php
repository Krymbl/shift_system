<?php

declare(strict_types=1);

namespace App\Dashboard\Service;

use App\Identity\Entity\User;
use App\Organization\Repository\EmployeeAssignmentRepository;
use App\Organization\Repository\EmployeeRepository;
use App\Organization\Repository\LocationRepository;
use App\Shift\Repository\ShiftRepository;
use App\Task\Repository\TaskRepository;
use App\Task\Service\TaskStatusChangeService;
use App\WorkOrder\Repository\WorkOrderRepository;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final readonly class SuperAdminDashboardService
{
    private const int PREVIEW_LIMIT = 3;

    public function __construct(
        private LocationRepository $locationRepository,
        private EmployeeRepository $employeeRepository,
        private EmployeeAssignmentRepository $assignmentRepository,
        private ShiftRepository $shiftRepository,
        private WorkOrderRepository $orderRepository,
        private TaskRepository $taskRepository,
        private TaskStatusChangeService $taskStatusChangeService,
    ) {
    }

    /** @throws AccessDeniedException */
    public function getData(User $user): array
    {
        if (!$user->isSuperAdmin() || $user->isDeactivated()) {
            throw new AccessDeniedException('Сводка системы недоступна');
        }

        $locations = $this->locationRepository->findOpenNamesByLocationIds(null);
        if ($locations === [] && $this->locationRepository->count([]) === 0) {
            return ['initialSetup' => true];
        }

        $employees = $this->assignmentRepository->countEmployeesByLocation();
        $shifts = $this->shiftRepository->countActiveByLocation();
        $orders = $this->orderRepository->countForDashboard();
        $now = new \DateTimeImmutable();
        $tasks = $this->taskRepository->countUnfinishedByLocation($now);
        $totals = [
            'employees' => $this->employeeRepository->count(['firedAt' => null]),
            'opened' => array_sum(array_column($shifts, 'opened')),
            'requested' => array_sum(array_column($shifts, 'requested')),
            'orders' => array_sum(array_column($orders, 'opened')),
            'unpaid' => array_sum(array_column($orders, 'unpaid')),
            'unassigned' => array_sum(array_column($tasks, 'unassigned')),
            'submitted' => array_sum(array_column($tasks, 'submitted')),
            'overdue' => array_sum(array_column($tasks, 'overdue')),
        ];

        $submitted = $totals['submitted'] ? $this->taskRepository->findSubmittedForOverview(self::PREVIEW_LIMIT) : [];
        $unassigned = array_filter(array_column($tasks, 'unassigned', 'locationId'));

        return [
            'initialSetup' => false,
            'locations' => $locations,
            'employees' => $employees,
            'shifts' => $shifts,
            'orders' => $orders,
            'tasks' => $tasks,
            'totals' => $totals,
            'requests' => $totals['requested'] ? $this->shiftRepository->findLatestRequests(self::PREVIEW_LIMIT) : [],
            'submitted' => $submitted,
            'latest' => $this->taskStatusChangeService->getLatestByTasks($submitted),
            'overdue' => $totals['overdue']
                ? $this->taskRepository->findOverdueForOverview($now, self::PREVIEW_LIMIT)
                : [],
            'unassigned' => array_slice($unassigned, 0, self::PREVIEW_LIMIT, true),
        ];
    }
}
