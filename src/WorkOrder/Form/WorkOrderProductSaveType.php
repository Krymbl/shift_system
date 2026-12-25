<?php

declare(strict_types=1);

namespace App\WorkOrder\Form;

use App\Catalog\Form\Autocomplete\ProductAutocompleteType;
use App\WorkOrder\Dto\WorkOrderProductSaveDto;
use App\WorkOrder\Form\Autocomplete\WorkOrderAutocompleteType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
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
                ->add('workOrderId', TextType::class, [
                    'label' => 'Заказ-наряд',
                    ...$displayOptions,
                    'data' => $dto?->workOrderId,
                    'attr' => ['class' => 'work-order-input'],
                ])
                ->add('productName', TextType::class, [
                    'label' => 'Товар',
                    ...$displayOptions,
                    'data' => $dto?->productName,
                    'help' => $dto?->productDetails,
                    'attr' => ['class' => 'product-input'],
                ]);
        } else {
            $builder
                ->add('workOrderId', WorkOrderAutocompleteType::class, [
                    'location_ids' => $options['location_ids'],
                ])
                ->add('productId', ProductAutocompleteType::class);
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
                'location_ids' => [],
            ])
            ->setAllowedTypes('location_ids', ['null', 'int[]'])
            ->setAllowedValues('mode', ['create', 'edit']);
    }
}
