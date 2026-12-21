<?php

declare(strict_types=1);

namespace App\Common\Util;

use Twig\Attribute\AsTwigFilter;

final class MoneyFormatter
{
    #[AsTwigFilter('money')]
    public static function format(int|string $kopecks, bool $group = true): string
    {
        $value = (string) $kopecks;
        $digits = str_pad(ltrim($value, '-'), 3, '0', STR_PAD_LEFT);
        $rubles = substr($digits, 0, -2);
        if ($group) {
            $rubles = preg_replace('/\B(?=(\d{3})+$)/', ' ', $rubles);
        }

        return (str_starts_with($value, '-') ? '-' : '') . $rubles . ',' . substr($digits, -2);
    }
}
