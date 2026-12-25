<?php

declare(strict_types=1);

namespace App\Catalog\Form\Autocomplete;

use App\Catalog\Service\Autocomplete\ProductAutocompleteService;
use App\Common\Autocomplete\Type\AutocompleteType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ProductAutocompleteType extends AbstractType
{
    public function __construct(
        private readonly ProductAutocompleteService $service,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                'include_inactive' => false,
                'route_parameters' => static fn (Options $options): array =>
                    ['includeInactive' => (int) $options['include_inactive']],
                'autocomplete_route' => 'api_product_autocomplete',
                'label_loader' => fn (Options $options): \Closure =>
                    fn (int $id): ?string => $this->service->getChoiceLabel($id, $options['include_inactive']),
                'label' => 'Товар',
                'placeholder' => 'Название или артикул',
                'attr' => ['class' => 'product-input'],
            ])
            ->setAllowedTypes('include_inactive', 'bool');
    }

    public function getParent(): string
    {
        return AutocompleteType::class;
    }
}
