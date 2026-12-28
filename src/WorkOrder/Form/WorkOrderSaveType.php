<?php

declare(strict_types=1);

namespace App\WorkOrder\Form;

use App\Customer\Form\Autocomplete\ClientAutocompleteType;
use App\Organization\Form\Autocomplete\LocationAutocompleteType;
use App\Task\Form\TaskSaveType;
use App\WorkOrder\Dto\WorkOrderProductSaveDto;
use App\WorkOrder\Dto\WorkOrderSaveDto;
use App\WorkOrder\Form\Autocomplete\WorkObjectAutocompleteType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class WorkOrderSaveType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var WorkOrderSaveDto|null $dto */
        $dto = $options['data'] ?? null;
        $displayOptions = [
            'mapped' => false,
            'disabled' => true,
            'required' => false,
        ];

        if ($options['mode'] === 'edit') {
            $builder
                ->add('locationName', TextType::class, [
                    'label' => 'Точка',
                    ...$displayOptions,
                    'data' => $dto?->locationName,
                    'attr' => ['class' => 'location-input'],
                ])
                ->add('clientName', TextType::class, [
                    'label' => 'Клиент',
                    ...$displayOptions,
                    'data' => $dto?->clientName,
                    'attr' => ['class' => 'client-input'],
                ])
                ->add('workObjectLabel', TextType::class, [
                    'label' => 'Объект',
                    ...$displayOptions,
                    'data' => $dto?->workObjectLabel,
                    'attr' => ['class' => 'work-object-input'],
                ]);
        } else {
            $builder
                ->add('locationId', LocationAutocompleteType::class, [
                    'location_ids' => $options['location_ids'],
                ])
                ->add('clientId', ClientAutocompleteType::class, [
                    'required' => false,
                ])
                ->add('workObjectId', WorkObjectAutocompleteType::class, [
                    'attr' => [
                        'class' => 'work-object-input',
                        'data-controller' => 'work-object-owner',
                        'data-action' => 'change->work-object-owner#select',
                    ],
                    'required' => false,
                ]);

            $collection = [
                'allow_add' => true,
                'allow_delete' => true,
                'entry_options' => ['mode' => 'order', 'label' => false],
            ];
            $product = new WorkOrderProductSaveDto();
            $product->quantity = '1';
            $builder
                ->add('tasks', CollectionType::class, [
                    ...$collection,
                    'entry_type' => TaskSaveType::class,
                    'prototype_name' => '__task__',
                    'label' => 'Работы',
                ])
                ->add('products', CollectionType::class, [
                    ...$collection,
                    'entry_type' => WorkOrderProductSaveType::class,
                    'prototype_name' => '__product__',
                    'prototype_data' => $product,
                    'label' => 'Товары',
                ]);
        }

        $builder->add('note', TextType::class, [
            'attr' => ['class' => 'note-input'],
            'property_path' => 'visitInfo[note]',
            'required' => false,
            'label' => 'Примечание к визиту',
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                'attr' => ['class' => 'work-order-save-form'],
                'data_class' => WorkOrderSaveDto::class,
                'mode' => 'create',
                'validation_groups' => static fn (Options $options): array =>
                    $options['mode'] === 'create' ? ['Default', 'order'] : ['Default'],
                'location_ids' => [],
            ])
            ->setAllowedTypes('location_ids', ['null', 'int[]'])
            ->setAllowedValues('mode', ['create', 'edit']);
    }
}
