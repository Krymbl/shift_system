<?php

declare(strict_types=1);

namespace App\Common\Form\ChoiceLoader;

use App\Common\Util\EntityId;
use Closure;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\Form\ChoiceList\ArrayChoiceList;
use Symfony\Component\Form\ChoiceList\ChoiceListInterface;
use Symfony\Component\Form\ChoiceList\Loader\ChoiceLoaderInterface;

#[Exclude]
final class AutocompleteChoiceLoader implements ChoiceLoaderInterface
{
    /** @var array<string, int> */
    private array $choices = [];

    /** @param Closure(int): ?string $getLabel */
    public function __construct(
        private readonly Closure $getLabel,
    ) {
    }

    public function loadChoiceList(?callable $value = null): ChoiceListInterface
    {
        return new ArrayChoiceList($this->choices, $value);
    }

    public function loadChoicesForValues(array $values, ?callable $value = null): array
    {
        $this->loadChoice($values);

        return $this->loadChoiceList($value)->getChoicesForValues($values);
    }

    public function loadValuesForChoices(array $choices, ?callable $value = null): array
    {
        $this->loadChoice($choices);

        return $this->loadChoiceList($value)->getValuesForChoices($choices);
    }

    private function loadChoice(array $values): void
    {
        if (count($values) !== 1) {
            return;
        }

        $id = filter_var(reset($values), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($id === false || in_array($id, $this->choices, true)) {
            return;
        }

        $label = ($this->getLabel)($id);
        $this->choices = $label === null ? [] : [$label => $id];
    }
}
