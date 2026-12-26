<?php

declare(strict_types=1);

namespace App\Identity\Dto;

use App\Common\Util\Normalizer;
use Symfony\Component\Validator\Constraints as Assert;

final class UserFirstLoginDto
{
    #[Assert\NotBlank(message: 'Почта обязательна')]
    #[Assert\Email(message: 'Введите почту в правильном формате: example@gmail.com')]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Почта должна содержать не больше {{ limit }} символов',
    )]
    public ?string $email = null {
        set => Normalizer::normalizeEmail($value);
    }

    #[Assert\NotBlank(message: 'Код обязателен')]
    #[Assert\Length(exactly: 48, exactMessage: 'Код содержит 48 символов')]
    public ?string $code = null;

    #[Assert\NotBlank(message: 'Пароль обязателен')]
    #[Assert\Length(
        min: 8,
        max: 100,
        minMessage: 'Пароль должен содержать минимум {{ limit }} символов',
        maxMessage: 'Пароль должен содержать не больше {{ limit }} символов',
    )]
    public ?string $password = null;
}
