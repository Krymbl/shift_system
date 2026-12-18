<?php

declare(strict_types=1);

namespace App\Task\Form;

use App\Catalog\Entity\ServiceType;
use App\Catalog\Repository\ServiceTypeRepository;
use App\Common\Form\KopeckType;
use App\Organization\Entity\Location;
use App\Organization\Entity\Position;
use App\Organization\Repository\LocationRepository;
use App\Organization\Repository\PositionRepository;
use App\Task\Dto\TaskSaveDto;
use App\WorkOrder\Entity\WorkOrder;
use App\WorkOrder\Repository\WorkOrderRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class TaskSaveType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var TaskSaveDto|null $dto */
        $dto = $options['data'] ?? null;
        $locationIds = $options['location_ids'];
        $displayOptions = [
            'mapped' => false,
            'disabled' => true,
            'required' => false,
        ];

        if ($options['is_create']) {
            $builder->add('serviceType', EntityType::class, [
                'label' => 'Услуга',
                'class' => ServiceType::class,
                'choice_label' => 'name',
                'required' => false,
                'placeholder' => 'Разовая задача',
                'attr' => ['class' => 'service-type-input', 'data-task-service' => ''],
                'query_builder' => static fn(ServiceTypeRepository $repository): QueryBuilder =>
                    $repository->createActiveListQueryBuilder(),
                //todo слишком затратно, при возможности убрать
                'choice_attr' => static function (ServiceType $service): array {
                    $items = [];
                    foreach ($service->getServiceChecklistItems() as $item) {
                        $items[] = $item->getText();
                    }

                    return [
                        'data-task-defaults' => json_encode([
                            'name' => $service->getName(),
                            'description' => $service->getDescription(),
                            'employeePay' => $service->getEmployeePay(),
                            'clientPrice' => $service->getClientPrice(),
                            'requiredPosition' => $service->getRequiredPosition()?->getId(),
                            'items' => $items,
                        ], JSON_THROW_ON_ERROR),
                    ];
                },
            ]);
        } else {
            $builder->add('serviceType', TextType::class, [
                'label' => 'Услуга',
                ...$displayOptions,
                'data' => $dto?->serviceType?->getName(),
                'attr' => ['class' => 'service-type-input', 'placeholder' => 'Разовая задача'],
            ]);
        }

        $builder
            ->add('name', TextType::class, [
                'attr' => ['class' => 'name-input'],
                'label' => 'Название',
            ])
            ->add('description', TextareaType::class, [
                'attr' => ['class' => 'description-input'],
                'label' => 'Описание',
                'required' => false,
            ]);

        if ($options['is_create']) {
            $builder
                ->add('location', EntityType::class, [
                    'label' => 'Точка',
                    'class' => Location::class,
                    'choice_label' => 'name',
                    'query_builder' => static fn (LocationRepository $repository): QueryBuilder =>
                        $repository->createOpenListQueryBuilder($locationIds),
                    'attr' => ['class' => 'location-input', 'data-task-location' => ''],
                ])
                ->add('workOrder', EntityType::class, [
                    'label' => 'Заказ-наряд',
                    'class' => WorkOrder::class,
                    'choice_label' => 'id',
                    'query_builder' => static fn (WorkOrderRepository $repository): QueryBuilder =>
                        $repository->createOpenListQueryBuilder($locationIds),
                    'choice_attr' => static fn (WorkOrder $order): array => [
                        'data-location-id' => $order->getLocation()->getId(),
                    ],
                    'attr' => ['class' => 'work-order-input', 'data-controller' => 'task-work-order'],
                    'required' => false,
                ]);
        } else {
            $builder
                ->add('location', TextType::class, [
                    'label' => 'Точка',
                    ...$displayOptions,
                    'data' => $dto?->location?->getName(),
                    'attr' => ['class' => 'location-input'],
                ])
                ->add('workOrder', TextType::class, [
                    'label' => 'Заказ-наряд',
                    ...$displayOptions,
                    'data' => $dto?->workOrder?->getId(),
                    'attr' => ['class' => 'work-order-input'],
                ]);
        }

        if ($options['editable_instructions']) {
            $builder->add('requiredPosition', EntityType::class, [
                'attr' => ['class' => 'required-position-input'],
                'label' => 'Рекомендуемая должность',
                'class' => Position::class,
                'choice_label' => 'name',
                'query_builder' => static fn (PositionRepository $repository): QueryBuilder =>
                    $repository->createActiveListQueryBuilder(),
                'required' => false,
            ]);
        } else {
            $builder->add('requiredPosition', TextType::class, [
                'label' => 'Рекомендуемая должность',
                ...$displayOptions,
                'data' => $dto?->requiredPosition?->getName(),
                'attr' => ['class' => 'required-position-input'],
            ]);
        }

        $builder->add('deadlineAt', DateTimeType::class, [
            'attr' => ['class' => 'deadline-at-input'],
            'label' => 'Дедлайн',
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
            'required' => false,
        ]);

        foreach (
            [
                'employeePay' => 'Оплата сотруднику, руб.',
                'clientPrice' => 'Цена для клиента, руб.',
            ] as $field => $label
        ) {
            $builder->add($field, KopeckType::class, [
                'label' => $label,
                'attr' => [
                    'class' => $field === 'employeePay' ? 'employee-pay-input' : 'client-price-input',
                ],
                'required' => $field === 'employeePay',
                'disabled' => !$options['is_create'],
            ]);
        }

        if (!$options['is_create'] && $options['editable_instructions']) {
            $builder->add('removedChecklistItemIds', CollectionType::class, [
                'entry_type' => HiddenType::class,
                'entry_options' => ['trim' => false, 'attr' => ['class' => 'removed-checklist-item-id-input']],
                'allow_add' => true,
                'allow_delete' => true,
                'label' => false,
                'row_attr' => ['hidden' => true],
                'attr' => ['data-removed-checklist-items' => ''],
            ]);
        }

        $builder->add('checklistItems', CollectionType::class, [
            'label' => 'Чек-лист',
            'entry_type' => TaskChecklistItemSaveType::class,
            'entry_options' => ['label' => false, 'row_attr' => ['data-checklist-row' => '']],
            'allow_add' => $options['editable_instructions'],
            'allow_delete' => $options['editable_instructions'],
            'disabled' => !$options['editable_instructions'],
            'attr' => $options['editable_instructions'] ? [
                'class' => 'checklist-items-input',
                'data-controller' => 'checklist',
            ] : ['class' => 'checklist-items-input'],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TaskSaveDto::class,
            'invalid_message' => 'Некорректные данные задачи. Обновите страницу и повторите ввод.',
            'is_create' => true,
            'location_ids' => [],
            'validation_groups' => static fn(FormInterface $form): array => $form->getConfig(
            )->getOption('is_create') ? ['Default', 'create'] : ['Default'],
            'editable_instructions' => true,
            'attr' => ['class' => 'task-save-form'],
        ]);
        $resolver->setAllowedTypes('location_ids', ['null', 'int[]']);
        $resolver->setAllowedTypes('is_create', 'bool');
        $resolver->setAllowedTypes('editable_instructions', 'bool');
    }
}
