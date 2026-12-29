<?php

declare(strict_types=1);

namespace App\Identity\Dto;

use App\Common\Util\Normalizer;
use App\Common\Validator\Phone;
use App\Identity\Entity\User;
use App\Identity\Enum\Gender;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[UniqueEntity(
    fields: ['email'],
    message: 'Пользователь с такой почтой уже существует. Для привязки профиля откройте карточку пользователя',
    entityClass: User::class,
    errorPath: 'email',
    identifierFieldNames: ['id'],
    groups: ['create']
)]
#[UniqueEntity(
    fields: ['phone'],
    message: 'Пользователь с таким номером уже существует',
    entityClass: User::class,
    errorPath: 'phone',
    identifierFieldNames: ['id'],
)]
final class UserSaveDto
{
    public ?int $id = null;

    #[Assert\NotBlank(message: 'Почта обязательна', groups: ['create'])]
    #[Assert\Email(message: 'Введите почту в правильном формате: example@gmail.com', groups: ['create'])]
    #[Assert\Length(
        max: 255,
        maxMessage: 'Почта должна содержать не больше {{ limit }} символов',
        groups: ['create']
    )]
    // phpcs:disable PSR2.Classes.PropertyDeclaration -- PHP 8.4 property hook
    public ?string $email = null {
        set => Normalizer::normalizeEmail($value);
    }
    // phpcs:enable PSR2.Classes.PropertyDeclaration

    #[Assert\NotBlank(message: 'Телефон обязателен')]
    #[Phone]
    // phpcs:disable PSR2.Classes.PropertyDeclaration -- PHP 8.4 property hook
    public ?string $phone = null {
        set => Normalizer::normalizePhone($value);
    }
    // phpcs:enable PSR2.Classes.PropertyDeclaration

    #[Assert\NotBlank(message: 'Фамилия обязательна')]
    #[Assert\Length(
        max: 100,
        maxMessage: 'Фамилия должна содержать не больше {{ limit }} символов',
    )]
    public ?string $lastName = null;

    #[Assert\NotBlank(message: 'Имя обязательно')]
    #[Assert\Length(
        max: 100,
        maxMessage: 'Имя должно содержать не больше {{ limit }} символов',
    )]
    public ?string $firstName = null;

    #[Assert\Length(
        max: 100,
        maxMessage: 'Отчество должно содержать не больше {{ limit }} символов',
    )]
    public ?string $patronymic = null;

    #[Assert\LessThanOrEqual(
        value: 'today',
        message: 'Дата рождения не может быть в будущем',
    )]
    public ?\DateTimeImmutable $birthday = null;

    public ?Gender $gender = null;

    public static function fromUser(User $user): self
    {
        $self = new self();

        $self->id = $user->getId();
        $self->email = $user->getEmail();
        $self->phone = $user->getPhone();
        $self->firstName = $user->getFirstName();
        $self->lastName = $user->getLastName();
        $self->patronymic = $user->getPatronymic();
        $self->birthday = $user->getBirthday();
        $self->gender = $user->getGender();

        return $self;
    }
}
