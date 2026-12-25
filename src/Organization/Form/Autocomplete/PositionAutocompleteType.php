<?php

declare(strict_types=1);

namespace App\Organization\Form\Autocomplete;

use App\Common\Autocomplete\Type\AutocompleteType;
use App\Organization\Service\Autocomplete\PositionAutocompleteService;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class PositionAutocompleteType extends AbstractType
{
    public function __construct(
        private readonly PositionAutocompleteService $service,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                'include_inactive' => false,
                'current_id' => null,
                'route_parameters' => static fn (Options $options): array =>
                    ['includeInactive' => (int) $options['include_inactive']],
                'autocomplete_route' => 'api_position_autocomplete',
                'label_loader' => fn (Options $options): \Closure =>
                    fn (int $id): ?string => $this->service->getChoiceLabel(
                        $id,
                        $options['include_inactive'] || $id === $options['current_id'],
                    ),
                'label' => 'Должность',
                'placeholder' => 'Название должности',
                'attr' => ['class' => 'position-input'],
            ])
            ->setAllowedTypes('include_inactive', 'bool')
            ->setAllowedTypes('current_id', ['null', 'int']);
    }

    public function getParent(): string
    {
        return AutocompleteType::class;
    }
}
