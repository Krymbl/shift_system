<?php

declare(strict_types=1);

namespace App\Catalog\Form\Autocomplete;

use App\Catalog\Service\Autocomplete\ServiceTypeAutocompleteService;
use App\Common\Autocomplete\Type\AutocompleteType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ServiceTypeAutocompleteType extends AbstractType
{
    public function __construct(
        private readonly ServiceTypeAutocompleteService $service,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                'include_inactive' => false,
                'route_parameters' => static fn (Options $options): array =>
                    ['includeInactive' => (int) $options['include_inactive']],
                'autocomplete_route' => 'api_service-type_autocomplete',
                'label_loader' => fn (Options $options): \Closure =>
                    fn (int $id): ?string => $this->service->getChoiceLabel($id, $options['include_inactive']),
                'label' => 'Услуга',
                'placeholder' => 'Название услуги',
                'attr' => ['class' => 'service-type-input'],
            ])
            ->setAllowedTypes('include_inactive', 'bool');
    }

    public function getParent(): string
    {
        return AutocompleteType::class;
    }
}
