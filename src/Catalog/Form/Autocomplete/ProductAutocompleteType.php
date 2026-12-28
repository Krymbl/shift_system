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
                'product_loader' => fn (Options $options): \Closure =>
                    function (int $id) use ($options): ?array {
                        static $products = [];

                        return $products[$id] ??= $this->service->getChoice($id, $options['include_inactive']);
                    },
                'label_loader' => static fn (Options $options): \Closure =>
                    static fn (int $id): ?string => $options['product_loader']($id)['text'] ?? null,
                'choice_attr' => static fn (Options $options): \Closure =>
                    static function (int $id) use ($options): array {
                        $product = $options['product_loader']($id);

                        return ['data-price' => $product['price'], 'data-unit' => $product['unit']];
                    },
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
