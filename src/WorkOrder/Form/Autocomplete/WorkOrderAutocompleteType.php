<?php

declare(strict_types=1);

namespace App\WorkOrder\Form\Autocomplete;

use App\Common\Autocomplete\Type\AutocompleteType;
use App\WorkOrder\Service\Autocomplete\WorkOrderAutocompleteService;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class WorkOrderAutocompleteType extends AbstractType
{
    public function __construct(
        private readonly WorkOrderAutocompleteService $service,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                'location_ids' => [],
                'autocomplete_route' => 'api_work-order_autocomplete',
                'label_loader' => fn (Options $options): \Closure =>
                    fn (int $id): ?string => $this->service->getChoiceLabel($id, $options['location_ids']),
                'label' => 'Заказ-наряд',
                'placeholder' => 'Номер заказа, точка или ФИО клиента',
                'attr' => ['class' => 'work-order-input'],
            ])
            ->setAllowedTypes('location_ids', ['null', 'int[]']);
    }

    public function getParent(): string
    {
        return AutocompleteType::class;
    }
}
