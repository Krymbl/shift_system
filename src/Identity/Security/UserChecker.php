<?php

declare(strict_types=1);

namespace App\Identity\Security;

use App\Identity\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final readonly class UserChecker implements UserCheckerInterface
{
    public function __construct(
        private bool $rootOnly = false
    )
    {
    }

    /** @throws BadCredentialsException */
    public function checkPreAuth(UserInterface $user): void
    {
        if ($user instanceof User && ($user->isFirstLoginPending() || $user->isSuperAdmin() !== $this->rootOnly)) {
            throw new BadCredentialsException();
        }
    }

    /** @throws CustomUserMessageAccountStatusException */
    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        if ($user instanceof User && $user->isDeactivated()) {
            throw new CustomUserMessageAccountStatusException('Учётная запись деактивирована');
        }
    }
}
