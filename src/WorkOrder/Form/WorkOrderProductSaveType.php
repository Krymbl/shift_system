<?php

declare(strict_types=1);

namespace App\WorkOrder\Form;

use App\Catalog\Form\Autocomplete\ProductAutocompleteType;
use App\WorkOrder\Dto\WorkOrderProductSaveDto;
use App\WorkOrder\Form\Autocomplete\WorkOrderAutocompleteType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class WorkOrderProductSaveType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var WorkOrderProductSaveDto|null $dto */
        $dto = $options['data'] ?? null;
        $displayOptions = [
            'mapped' => false,
            'disabled' => true,
            'required' => false,
        ];

        if ($options['mode'] === 'edit') {
            $builder
                ->add('originalQuantity', HiddenType::class)
                ->add('workOrderId', TextType::class, [
                    'label' => 'Заказ-наряд',
                    ...$displayOptions,
                    'data' => $dto?->workOrderId,
                    'attr' => ['class' => 'work-order-input'],
                ])
                ->add('productLabel', TextType::class, [
                    'label' => 'Товар',
                    ...$displayOptions,
                    'data' => $dto?->productLabel,
                    'attr' => ['class' => 'product-input'],
                ]);
        } else {
            if ($options['mode'] === 'create') {
                $builder->add('workOrderId', WorkOrderAutocompleteType::class, [
                    'location_ids' => $options['location_ids'],
                    'disabled' => $dto?->workOrderId !== null,
                ]);
            }
            if ($options['mode'] === 'order') {
                $builder->add('expectedPrice', HiddenType::class);
            }
            $builder->add('productId', ProductAutocompleteType::class);
        }

        $builder->add('quantity', TextType::class, [
            'label' => 'Количество',
            'attr' => ['class' => 'quantity-input', 'inputmode' => 'decimal'],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                'attr' => ['class' => 'work-order-product-save-form'],
                'data_class' => WorkOrderProductSaveDto::class,
                'mode' => 'create',
                'validation_groups' => static fn (Options $options): array =>
                    ['Default', $options['mode']],
                'location_ids' => [],
            ])
            ->setAllowedTypes('location_ids', ['null', 'int[]'])
            ->setAllowedValues('mode', ['create', 'edit', 'order']);
    }
}
