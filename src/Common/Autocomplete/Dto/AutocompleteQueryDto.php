<?php

declare(strict_types=1);

namespace App\Common\Autocomplete\Dto;

use App\Common\Dto\Filter\AbstractFilterDto;

final readonly class AutocompleteQueryDto
{
    public function __construct(
        public string $search,
        public int $offset,
        public int $limit,
    ) {
    }

    public function isValid(): bool
    {
        return mb_strlen($this->search) <= AbstractFilterDto::SEARCH_MAX_LENGTH;
    }
}
