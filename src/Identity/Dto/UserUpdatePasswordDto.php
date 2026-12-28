<?php

declare(strict_types=1);

namespace App\Identity\Dto;

use App\Common\Validator\Password;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints as Assert;

final class UserUpdatePasswordDto
{
    #[Assert\NotBlank(message: 'Введите текущий пароль')]
    #[UserPassword(message: 'Текущий пароль неверный')]
    public ?string $currentPassword = null;

    #[Assert\NotBlank(message: 'Пароль обязателен')]
    #[Password]
    public ?string $newPassword = null;
}
