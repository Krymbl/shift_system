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

    public static function parse(string $value): int
    {
        if (!preg_match('/^([0-9]+)(?:[.,]([0-9]{1,2}))?$/D', $value, $parts)) {
            throw new \InvalidArgumentException('Некорректная сумма');
        }

        $fraction = str_pad($parts[2] ?? '', 2, '0');
        $kopecks = ltrim($parts[1] . $fraction, '0');
        $maximum = (string) PHP_INT_MAX;

        if (
            strlen($kopecks) > strlen($maximum)
            || (strlen($kopecks) === strlen($maximum) && strcmp($kopecks, $maximum) > 0)
        ) {
            throw new \InvalidArgumentException('Сумма превышает допустимое значение');
        }

        return (int) $kopecks;
    }
}
