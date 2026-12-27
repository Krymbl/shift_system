<?php

declare(strict_types=1);

namespace App\Identity\Dto;

final readonly class FirstLoginCodeDto
{
    public function __construct(
        public string $code,
        public bool $emailQueued,
    ) {
    }
}
