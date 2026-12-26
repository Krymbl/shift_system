<?php

declare(strict_types=1);

namespace App\Common\Validator;

use Symfony\Component\Validator\Constraint;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class Phone extends Constraint
{
    public string $message = 'Проверьте номер телефона, например +7 900 255-45-36 или 8 900 255-45-36';
}
