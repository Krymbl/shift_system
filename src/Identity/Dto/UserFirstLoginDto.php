<?php

declare(strict_types=1);

namespace App\Identity\Dto;

use App\Common\Util\Normalizer;
use App\Common\Validator\Password;
use Symfony\Component\Validator\Constraints as Assert;

final class UserFirstLoginDto
{
    #[Assert\NotBlank(message: 'Почта обязательна')]
    #[Assert\Email(message: 'Введите почту в правильном формате: example@gmail.com')]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Почта должна содержать не больше {{ limit }} символов',
    )]
    // phpcs:disable PSR2.Classes.PropertyDeclaration -- PHP 8.4 property hook
    public ?string $email = null {
        set => Normalizer::normalizeEmail($value);
    }
    // phpcs:enable PSR2.Classes.PropertyDeclaration

    #[Assert\NotBlank(message: 'Код обязателен')]
    #[Assert\Length(exactly: 48, exactMessage: 'Код содержит 48 символов')]
    public ?string $code = null;

    #[Assert\NotBlank(message: 'Пароль обязателен')]
    #[Password]
    public ?string $password = null;
}
