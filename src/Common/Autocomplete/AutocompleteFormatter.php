<?php

declare(strict_types=1);

namespace App\Common\Autocomplete;

final class AutocompleteFormatter
{
    /** @param array{lastName: ?string, firstName: ?string, patronymic: ?string} $row */
    public static function fullName(array $row): string
    {
        return trim($row['lastName'] . ' ' . $row['firstName'] . ' ' . $row['patronymic']);
    }
}
