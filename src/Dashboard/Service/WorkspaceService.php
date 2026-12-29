<?php

declare(strict_types=1);

namespace App\Dashboard\Service;

use App\Identity\Entity\User;
use App\Identity\Enum\Role;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Twig\Attribute\AsTwigFunction;

final readonly class WorkspaceService
{
    private const string SESSION_KEY = 'workspace';

    public function __construct(
        private RequestStack $requestStack,
    ) {
    }

    /** @return array{available: array<string, string>, current: ?string} */
    #[AsTwigFunction('workspace_context')]
    public function getContext(User $user): array
    {
        $available = $this->getAvailable($user);
        $session = $this->requestStack->getSession();
        $selection = $session->get(self::SESSION_KEY);

        if (
            $selection !== null
            && ($selection['userId'] !== $user->getId() || !isset($available[$selection['role']]))
        ) {
            $session->remove(self::SESSION_KEY);
            $selection = null;
        }

        return [
            'available' => $available,
            'current' => $selection['role'] ?? array_key_first($available),
        ];
    }

    /** @throws AccessDeniedException */
    public function select(User $user, string $role): void
    {
        if (!isset($this->getAvailable($user)[$role])) {
            throw new AccessDeniedException('Рабочее пространство недоступно');
        }

        $this->requestStack->getSession()->set(self::SESSION_KEY, [
            'userId' => $user->getId(),
            'role' => $role,
        ]);
    }

    /** @return array<string, string> */
    private function getAvailable(User $user): array
    {
        if ($user->isSuperAdmin()) {
            return [Role::SUPER_ADMIN->value => 'Суперадминистратор'];
        }

        $available = [];
        foreach ([Role::EMPLOYEE, Role::ADMIN, Role::CLIENT] as $role) {
            if ($user->hasRole($role)) {
                $available[$role->value] = $role->getTitle();
            }
        }

        return $available;
    }
}
