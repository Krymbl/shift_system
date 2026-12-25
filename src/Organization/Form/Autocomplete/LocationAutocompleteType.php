<?php

declare(strict_types=1);

namespace App\Organization\Form\Autocomplete;

use App\Common\Autocomplete\Type\AutocompleteType;
use App\Organization\Service\Autocomplete\LocationAutocompleteService;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class LocationAutocompleteType extends AbstractType
{
    public function __construct(
        private readonly LocationAutocompleteService $service,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                'location_ids' => [],
                'include_inactive' => false,
                'route_parameters' => static fn (Options $options): array =>
                    ['includeInactive' => (int) $options['include_inactive']],
                'autocomplete_route' => 'api_location_autocomplete',
                'label_loader' => fn (Options $options): \Closure =>
                    fn (int $id): ?string => $this->service->getChoiceLabel(
                        $id,
                        $options['location_ids'],
                        $options['include_inactive'],
                    ),
                'label' => 'Точка',
                'placeholder' => 'Название или адрес точки',
                'attr' => ['class' => 'location-input'],
            ])
            ->setAllowedTypes('include_inactive', 'bool')
            ->setAllowedTypes('location_ids', ['null', 'int[]']);
    }

    public function getParent(): string
    {
        return AutocompleteType::class;
    }
}
