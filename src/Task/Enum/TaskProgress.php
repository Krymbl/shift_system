<?php

declare(strict_types=1);

namespace App\Task\Enum;

enum TaskProgress: string
{
    case UNFINISHED = 'unfinished';
    case OVERDUE = 'overdue';

    public function getTitle(): string
    {
        return match ($this) {
            self::UNFINISHED => 'Незавершённые',
            self::OVERDUE => 'Просроченные',
        };
    }
}
