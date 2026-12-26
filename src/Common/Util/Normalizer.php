<?php

declare(strict_types=1);

namespace App\Common\Util;

final class Normalizer
{
    public static function normalizeEmail(?string $email): ?string
    {
        return $email === null ? null : mb_strtolower(trim($email));
    }

    public static function normalizePhone(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        if (!preg_match('/^\+?[\d\s()-]+$/D', $phone)) {
            return $phone;
        }

        $digits = preg_replace('/\D/', '', $phone);

        if ($digits === '') {
            return null;
        }

        $digits = match (true) {
            strlen($digits) === 11 && str_starts_with($digits, '8') => '7' . substr($digits, 1),
            strlen($digits) === 10 && str_starts_with($digits, '9') => '7' . $digits,
            default => $digits,
        };

        return '+' . $digits;
    }

    public static function normalizeArticle(?string $article): ?string
    {
        if ($article === null) {
            return null;
        }

        $article = mb_strtoupper(preg_replace('/\s+/u', '', $article));

        return $article === '' ? null : $article;
    }

    public static function normalizeIdentifier(?string $identifier): ?string
    {
        $identifier = self::normalizeArticle($identifier);

        return $identifier === null ? null : strtr($identifier, [
            'А' => 'A', 'В' => 'B', 'Е' => 'E', 'К' => 'K',
            'М' => 'M', 'Н' => 'H', 'О' => 'O', 'Р' => 'P',
            'С' => 'C', 'Т' => 'T', 'У' => 'Y', 'Х' => 'X',
        ]);
    }
}
