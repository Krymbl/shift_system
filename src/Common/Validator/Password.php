<?php

declare(strict_types=1);

namespace App\Common\Validator;

use Symfony\Component\Validator\Constraint;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class Password extends Constraint
{
    public const int MIN_LENGTH = 8;
    public const int MAX_LENGTH = 100;
    public const string REQUIREMENTS =
        'Пароль должен содержать от ' . self::MIN_LENGTH . ' до ' . self::MAX_LENGTH . ' символов и хотя бы одну цифру';
}
