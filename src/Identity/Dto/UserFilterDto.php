<?php

declare(strict_types=1);

namespace App\Identity\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class UserFilterDto
{
    public const int SEARCH_MAX_LENGTH = 100;

    public const array SORT_FIELDS = [
        'lastName' => 'Фамилия',
        'firstName' => 'Имя',
        'email' => 'Почта',
        'phone' => 'Телефон',
        'createdAt' => 'Дата создания',
        'deactivatedAt' => 'Дата деактивации',
    ];

    public ?int $userId = null;

    #[Assert\Length(max: self::SEARCH_MAX_LENGTH, maxMessage: 'Сократите запрос до {{ limit }} символов')]
    public ?string $search = null;

    public ?bool $active = null;

    /** @var array<string, 'ASC'|'DESC'> */
    public array $sort = [];
}
