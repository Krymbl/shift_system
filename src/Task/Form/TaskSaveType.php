<?php

declare(strict_types=1);

namespace App\Task\Form;

use App\Catalog\Form\Autocomplete\ServiceTypeAutocompleteType;
use App\Common\Form\ChecklistItemSaveType;
use App\Common\Form\KopeckType;
use App\Organization\Form\Autocomplete\LocationAutocompleteType;
use App\Organization\Form\Autocomplete\PositionAutocompleteType;
use App\Task\Dto\TaskChecklistItemSaveDto;
use App\Task\Dto\TaskSaveDto;
use App\WorkOrder\Form\Autocomplete\WorkOrderAutocompleteType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class TaskSaveType extends AbstractType
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var TaskSaveDto|null $dto */
        $dto = $options['data'] ?? null;
        $fromOrder = $options['mode'] === 'create' && $dto?->workOrderId !== null;
        $displayOptions = [
            'mapped' => false,
            'disabled' => true,
            'required' => false,
        ];

        if ($options['mode'] !== 'edit') {
            $builder->add('serviceTypeId', ServiceTypeAutocompleteType::class, [
                'required' => false,
                'placeholder' => 'Разовая задача или поиск услуги',
                'attr' => [
                    'class' => 'service-type-input',
                    'data-task-service' => '',
                    'data-service-url' => $this->urlGenerator->generate('api_service-type_show', ['id' => 0]),
                ],
            ]);
        } else {
            $builder->add('serviceTypeName', TextType::class, [
                'label' => 'Услуга',
                ...$displayOptions,
                'data' => $dto?->serviceTypeName,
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

        if ($options['mode'] === 'create') {
            $builder
                ->add('locationId', LocationAutocompleteType::class, [
                    'location_ids' => $options['location_ids'],
                    'disabled' => $fromOrder,
                    'attr' => ['class' => 'location-input', 'data-task-location' => ''],
                ])
                ->add('workOrderId', WorkOrderAutocompleteType::class, [
                    'location_ids' => $options['location_ids'],
                    'disabled' => $fromOrder,
                    'required' => false,
                    'attr' => $fromOrder ? ['class' => 'work-order-input'] : [
                        'class' => 'work-order-input',
                        'data-controller' => 'task-work-order',
                    ],
                ]);
        } elseif ($options['mode'] === 'edit') {
            $builder
                ->add('locationName', TextType::class, [
                    'label' => 'Точка',
                    ...$displayOptions,
                    'data' => $dto?->locationName,
                    'attr' => ['class' => 'location-input'],
                ])
                ->add('workOrderId', TextType::class, [
                    'label' => 'Заказ-наряд',
                    ...$displayOptions,
                    'data' => $dto?->workOrderId,
                    'attr' => ['class' => 'work-order-input'],
                ]);
        }

        if ($options['editable_instructions']) {
            $builder->add('requiredPositionId', PositionAutocompleteType::class, [
                'current_id' => $dto?->requiredPositionId,
                'label' => 'Рекомендуемая должность',
                'attr' => ['class' => 'required-position-input'],
                'required' => false,
            ]);
            $builder->add('hours', IntegerType::class, [
                'label' => 'Время на выполнение, часы',
                'required' => false,
                'invalid_message' => 'Введите целое число часов',
                'attr' => ['min' => 0, 'step' => 1],
            ]);
            $builder->add('minutes', IntegerType::class, [
                'label' => 'Минуты',
                'required' => false,
                'invalid_message' => 'Введите целое число минут',
                'attr' => ['min' => 0, 'max' => 59, 'step' => 1],
                'help' => 'Отсчёт начнётся при назначении. Для задачи без дедлайна оставьте оба поля пустыми.',
            ]);
        } else {
            $builder->add('requiredPositionName', TextType::class, [
                'label' => 'Рекомендуемая должность',
                ...$displayOptions,
                'data' => $dto?->requiredPositionName,
                'attr' => ['class' => 'required-position-input'],
            ]);
            $builder->add('deadlineAt', DateTimeType::class, [
                'attr' => ['class' => 'deadline-at-input'],
                'label' => 'Дедлайн',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'with_seconds' => true,
                'required' => false,
            ]);
        }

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
                'required' => $field === 'employeePay' || $fromOrder || $options['mode'] === 'order',
                'disabled' => $options['mode'] === 'edit',
            ]);
        }

        if ($options['mode'] === 'edit' && $options['editable_instructions']) {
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
            'entry_type' => ChecklistItemSaveType::class,
            'entry_options' => [
                'data_class' => TaskChecklistItemSaveDto::class,
                'label' => false,
                'attr' => ['class' => 'task-checklist-item-save-form'],
                'row_attr' => ['data-checklist-row' => ''],
            ],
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
        $resolver
            ->setDefaults([
                'data_class' => TaskSaveDto::class,
                'invalid_message' => 'Некорректные данные задачи. Обновите страницу и повторите ввод',
                'mode' => 'create',
                'location_ids' => [],
                'validation_groups' => static fn (FormInterface $form): array =>
                    ['Default', $form->getConfig()->getOption('mode')],
                'editable_instructions' => true,
                'attr' => ['class' => 'task-save-form'],
            ])
            ->setAllowedTypes('location_ids', ['null', 'int[]'])
            ->setAllowedValues('mode', ['create', 'edit', 'order'])
            ->setAllowedTypes('editable_instructions', 'bool');
    }
}
