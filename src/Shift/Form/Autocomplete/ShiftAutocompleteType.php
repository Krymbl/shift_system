<?php

declare(strict_types=1);

namespace App\Shift\Form\Autocomplete;

use App\Common\Autocomplete\Type\AutocompleteType;
use App\Shift\Service\Autocomplete\ShiftAutocompleteService;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ShiftAutocompleteType extends AbstractType
{
    public function __construct(
        private readonly ShiftAutocompleteService $service,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                'route_parameters' => static fn (Options $options): array => ['locationId' => $options['location_id']],
                'autocomplete_route' => 'api_shift_autocomplete',
                'label_loader' => fn (Options $options): \Closure =>
                    fn (int $id): ?string => $this->service->getChoiceLabel($id, $options['location_id']),
                'label' => 'Открытая смена',
                'placeholder' => 'Номер смены, ФИО или должность',
                'attr' => ['class' => 'shift-input'],
            ])->setRequired('location_id')
            ->setAllowedTypes('location_id', 'int');
    }

    public function getParent(): string
    {
        return AutocompleteType::class;
    }
}
