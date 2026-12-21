<?php

declare(strict_types=1);

namespace App\Identity\Entity;

use App\Common\Trait\TimestampableTrait;
use App\Common\Util\Normalizer;
use App\Identity\Enum\Gender;
use App\Identity\Enum\Role;
use App\Identity\Repository\UserRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'users', options: ['comment' => 'Пользователи'])]
#[ORM\UniqueConstraint(name: 'users_email_unique', columns: ['email'])]
#[ORM\UniqueConstraint(name: 'users_phone_unique', columns: ['phone'])]
#[ORM\HasLifecycleCallbacks]
class User implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    use TimestampableTrait;

    public const string FIRST_LOGIN_PENDING = '!pending';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'integer')]
    private ?int $id = null;

    //users_email_lower_check
    #[ORM\Column(
        type: 'string',
        length: 255,
        options: ['comment' => 'Почта - логин. Уникальная, хранится в нижнем регистре']
    )]
    private string $email;

    #[ORM\Column(
        type: 'string',
        length: 30,
        options: ['comment' => 'Телефон в едином формате, уникальный']
    )]
    private string $phone;

    #[ORM\Column(type: 'string', length: 255, options: ['comment' => 'Хэш пароля'])]
    private string $password;

    /**
     * @var list<string>
     */
    #[ORM\Column(type: 'json', options: ['default' => '[]', 'comment' => 'Роли'])]
    private array $roles = [];

    #[ORM\Column(type: 'string', length: 100, options: ['comment' => 'Фамилия'])]
    private string $lastName;

    #[ORM\Column(type: 'string', length: 100, options: ['comment' => 'Имя'])]
    private string $firstName;

    #[ORM\Column(type: 'string', length: 100, nullable: true, options: ['comment' => 'Отчество'])]
    private ?string $patronymic = null;

    #[ORM\Column(type: 'date_immutable', nullable: true, options: ['comment' => 'День рождения'])]
    private ?\DateTimeImmutable $birthday = null;

    //users_gender_check
    #[ORM\Column(
        type: 'string',
        length: 1,
        nullable: true,
        enumType: Gender::class,
        options: ['comment' => 'Пол: m или f']
    )]
    private ?Gender $gender = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true, options: ['comment' => 'Дата и время деактивации'])]
    private ?\DateTimeImmutable $deactivatedAt = null;

    public function __construct(
        string $email,
        string $phone,
        string $password,
        Role $role,
        string $firstName,
        string $lastName,
        ?string $patronymic = null,
        ?\DateTimeImmutable $birthday = null,
        ?Gender $gender = null,
    ) {
        $this->setEmail($email);
        $this->setPhone($phone);
        $this->password = $password;
        $this->addRole($role);
        $this->firstName = $firstName;
        $this->lastName = $lastName;
        $this->patronymic = $patronymic;
        $this->birthday = $birthday;
        $this->gender = $gender;
    }

    public function getFullName(): string
    {
        $result = $this->firstName . ' ' . $this->lastName;

        if ($this->patronymic !== null) {
            $result .= ' ' . $this->patronymic;
        }

        return $result;
    }

    public function isFirstLoginPending(): bool
    {
        return str_starts_with($this->password, self::FIRST_LOGIN_PENDING);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): void
    {
        $this->email = mb_strtolower(trim($email));
    }

    public function getPhone(): string
    {
        return $this->phone;
    }

    public function setPhone(string $phone): void
    {
        $this->phone = Normalizer::normalizePhone($phone);
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): void
    {
        $this->password = $password;
    }

    /**
     * @return list<string>
     */
    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, Role::USER->value]));
    }

    /**
     * @param list<Role> $roles
     */
    public function setRoles(array $roles): void
    {
        $assignedRoles = array_filter(
            $roles,
            static fn (Role $role): bool => $role !== Role::USER,
        );

        $values = array_map(
            static fn (Role $role): string => $role->value,
            $assignedRoles,
        );

        $this->roles = array_values(array_unique($values));
    }

    public function hasRole(Role $role): bool
    {
        return $role === Role::USER || in_array($role->value, $this->roles, true);
    }

    public function isClient(): bool
    {
        return $this->hasRole(Role::CLIENT);
    }

    public function isEmployee(): bool
    {
        return $this->hasRole(Role::EMPLOYEE);
    }

    public function hasProfiles(): bool
    {
        return $this->isEmployee() || $this->isClient();
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(Role::ADMIN);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Role::SUPER_ADMIN);
    }

    public function addRole(Role $role): void
    {
        if (!$this->hasRole($role)) {
            $this->roles[] = $role->value;
        }
    }

    public function removeRole(Role $role): void
    {
        $this->roles = array_values(array_diff($this->roles, [$role->value]));
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function setFirstName(string $firstName): void
    {
        $this->firstName = $firstName;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function setLastName(string $lastName): void
    {
        $this->lastName = $lastName;
    }

    public function getPatronymic(): ?string
    {
        return $this->patronymic;
    }

    public function setPatronymic(?string $patronymic): void
    {
        $this->patronymic = $patronymic;
    }

    public function getBirthday(): ?\DateTimeImmutable
    {
        return $this->birthday;
    }

    public function setBirthday(?\DateTimeImmutable $birthday): void
    {
        $this->birthday = $birthday;
    }

    public function getGender(): ?Gender
    {
        return $this->gender;
    }

    public function setGender(?Gender $gender): void
    {
        $this->gender = $gender;
    }

    public function isDeactivated(): bool
    {
        return $this->deactivatedAt !== null;
    }

    public function getDeactivatedAt(): ?\DateTimeImmutable
    {
        return $this->deactivatedAt;
    }

    public function setDeactivatedAt(?\DateTimeImmutable $deactivatedAt): void
    {
        $this->deactivatedAt = $deactivatedAt;
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self
            && $this->getId() === $user->getId()
            && !$user->isDeactivated()
            && $this->getUserIdentifier() === $user->getUserIdentifier()
            && $this->getRoles() === $user->getRoles()
            && hash_equals($this->getPassword(), $user->getPassword());
    }
}
