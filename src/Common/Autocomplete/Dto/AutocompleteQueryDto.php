<?php

declare(strict_types=1);

namespace App\Common\Autocomplete\Dto;

use App\Common\Dto\Filter\AbstractFilterDto;

final readonly class AutocompleteQueryDto
{
    public const int NAME_MIN_LENGTH = 2;

    public function __construct(
        public string $search,
        public int $offset,
        public int $limit,
    ) {
    }

    public function isValid(int $minLength = 1): bool
    {
        $length = mb_strlen($this->search);

        return $length >= $minLength && $length <= AbstractFilterDto::SEARCH_MAX_LENGTH;
    }
}
