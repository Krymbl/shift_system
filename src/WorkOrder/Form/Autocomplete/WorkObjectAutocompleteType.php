<?php

declare(strict_types=1);

namespace App\WorkOrder\Form\Autocomplete;

use App\Common\Autocomplete\Type\AutocompleteType;
use App\WorkOrder\Service\Autocomplete\WorkObjectAutocompleteService;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class WorkObjectAutocompleteType extends AbstractType
{
    public function __construct(
        private readonly WorkObjectAutocompleteService $service,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                'include_inactive' => false,
                'route_parameters' => static fn (Options $options): array =>
                    ['includeInactive' => (int) $options['include_inactive']],
                'autocomplete_route' => 'api_work-object_autocomplete',
                'label_loader' => fn (Options $options): \Closure =>
                    fn (int $id): ?string => $this->service->getChoiceLabel($id, $options['include_inactive']),
                'label' => 'Объект',
                'placeholder' => 'Идентификатор или ФИО владельца',
                'attr' => ['class' => 'work-object-input'],
            ])
            ->setAllowedTypes('include_inactive', 'bool');
    }

    public function getParent(): string
    {
        return AutocompleteType::class;
    }
}
