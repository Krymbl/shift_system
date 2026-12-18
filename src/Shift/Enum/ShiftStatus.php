<?php

declare(strict_types=1);

namespace App\Shift\Enum;

enum ShiftStatus: string
{
    case REQUESTED = 'requested';
    case REJECTED = 'rejected';
    case OPEN = 'open';
    case CLOSED = 'closed';
    case FORCED_CLOSED = 'forced_closed';

    public function getTitle(): string
    {
        return match ($this) {
            self::REQUESTED => 'Заявка подана',
            self::REJECTED => 'Заявка отклонена',
            self::OPEN => 'Смена открыта',
            self::CLOSED => 'Смена закрыта',
            self::FORCED_CLOSED => 'Смена закрыта принудительно',
        };
    }
}
