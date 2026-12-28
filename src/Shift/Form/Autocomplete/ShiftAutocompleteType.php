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
                //todo не много ли подгрузок?
                'selected_shift' => fn (Options $options): ?array => ($options['data'] ?? 0) > 0
                    ? $this->service->getChoice($options['data'], $options['location_id'])
                    : null,
                'label_loader' => fn (Options $options): \Closure =>
                    function (int $id) use ($options): ?string {
                        $choice = $id === ($options['data'] ?? null)
                            ? $options['selected_shift']
                            : $this->service->getChoice($id, $options['location_id']);

                        return $choice['text'] ?? null;
                    },
                'choice_attr' => static fn (Options $options): \Closure =>
                    static fn (): array => $options['selected_shift'] === null ? [] : [
                        'data-position-id' => $options['selected_shift']['positionId'],
                        'data-position-name' => $options['selected_shift']['positionName'],
                    ],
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
