<?php

declare(strict_types=1);

namespace App\Common\Dto\Filter;

use Symfony\Component\Validator\Constraints as Assert;

abstract class AbstractFilterDto
{
    public const int SEARCH_MAX_LENGTH = 100;

    #[Assert\Length(max: self::SEARCH_MAX_LENGTH, maxMessage: 'Сократите запрос до {{ limit }} символов')]
    public ?string $search = null;

    /** @var array<string, 'ASC'|'DESC'> */
    public array $sort = [];
}
