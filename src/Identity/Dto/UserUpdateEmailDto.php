<?php

declare(strict_types=1);

namespace App\Identity\Dto;

use App\Common\Util\Normalizer;
use App\Identity\Entity\User;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints as Assert;

#[UniqueEntity(
    fields: ['email'],
    message: 'Пользователь с такой почтой уже существует',
    entityClass: User::class,
    errorPath: 'email',
    identifierFieldNames: ['id'],
)]
final class UserUpdateEmailDto
{
    public ?int $id = null;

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

    #[Assert\NotBlank(message: 'Введите текущий пароль')]
    #[UserPassword(message: 'Текущий пароль неверный')]
    public ?string $currentPassword = null;

    public static function fromUser(User $user): self
    {
        $self = new self();
        $self->id = $user->getId();
        $self->email = $user->getEmail();

        return $self;
    }
}
