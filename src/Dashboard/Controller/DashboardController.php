<?php

declare(strict_types=1);

namespace App\Dashboard\Controller;

use App\Dashboard\Service\AdminDashboardService;
use App\Dashboard\Service\ClientDashboardService;
use App\Dashboard\Service\EmployeeDashboardService;
use App\Dashboard\Service\SuperAdminDashboardService;
use App\Dashboard\Service\WorkspaceService;
use App\Identity\Entity\User;
use App\Identity\Enum\Role;
use App\Task\Exception\Task\TaskTransitionNotAllowedException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

final class DashboardController extends AbstractController
{
    public function __construct(
        private readonly WorkspaceService $workspaceService,
        #[Autowire(lazy: true)]
        private readonly EmployeeDashboardService $employeeDashboard,
        #[Autowire(lazy: true)]
        private readonly AdminDashboardService $adminDashboard,
        #[Autowire(lazy: true)]
        private readonly SuperAdminDashboardService $superAdminDashboard,
        #[Autowire(lazy: true)]
        private readonly ClientDashboardService $clientDashboard,
    ) {
    }

    /**
     * @throws AccessDeniedException
     * @throws TaskTransitionNotAllowedException
     */
    #[Route(path: '/', name: 'home', methods: ['GET'])]
    public function home(#[CurrentUser] User $user, Request $request): Response
    {
        $workspace = $this->workspaceService->getContext($user);
        if ($workspace['current'] === null) {
            return $this->redirectToRoute('profile_show');
        }

        if ($workspace['current'] === Role::EMPLOYEE->value) {
            return $this->render('dashboard/employee.html.twig', [
                'workspace' => $workspace,
                ...$this->employeeDashboard->getData($user),
            ]);
        }

        if ($workspace['current'] === Role::SUPER_ADMIN->value && !$request->query->has('locationId')) {
            return $this->render('dashboard/super_admin.html.twig', [
                'workspace' => $workspace,
                ...$this->superAdminDashboard->getData($user),
            ]);
        }

        if (in_array($workspace['current'], [Role::ADMIN->value, Role::SUPER_ADMIN->value], true)) {
            $locationId = $request->query->has('locationId') ? $request->query->getInt('locationId') : null;

            return $this->render('dashboard/admin.html.twig', [
                'workspace' => $workspace,
                ...$this->adminDashboard->getData($user, $locationId, $request->query->getInt('page', 1)),
            ]);
        }

        return $this->render('dashboard/home.html.twig', [
            'workspace' => $workspace,
            ...$this->clientDashboard->getData($user),
        ]);
    }

    /** @throws AccessDeniedException */
    #[Route(path: '/workspace', name: 'workspace_switch', methods: ['POST'])]
    #[IsCsrfTokenValid(id: 'workspace_switch')]
    public function switchWorkspace(Request $request, #[CurrentUser] User $user): Response
    {
        $this->workspaceService->select($user, $request->request->getString('workspace'));

        return $this->redirectToRoute('home', [], Response::HTTP_SEE_OTHER);
    }
}
