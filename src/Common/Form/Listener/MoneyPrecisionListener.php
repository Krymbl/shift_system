<?php

declare(strict_types=1);

namespace App\Common\Form\Listener;

use Symfony\Component\Form\Event\PreSubmitEvent;
use Symfony\Component\Form\Exception\TransformationFailedException;

final class MoneyPrecisionListener
{
    public function __invoke(PreSubmitEvent $event): void
    {
        $value = $event->getData();
        if ($value === null || $value === '') {
            return;
        }

        if (!preg_match('/^[+-]?(?:[0-9]+(?:[.,][0-9]{0,2})?|[.,][0-9]{1,2})$/D', $value)) {
            throw new TransformationFailedException('Введите сумму с точностью до копеек');
        }
    }
}
