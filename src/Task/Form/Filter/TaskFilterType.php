<?php

declare(strict_types=1);

namespace App\Task\Form\Filter;

use App\Common\Form\Filter\AbstractFilterType;
use App\Task\Dto\Filter\TaskFilterDto;
use App\Task\Enum\TaskStatus;
use App\Task\Form\Autocomplete\TaskAutocompleteType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class TaskFilterType extends AbstractFilterType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['admin']) {
            $builder->add('taskId', TaskAutocompleteType::class, [
                'required' => false,
                'location_ids' => $options['location_ids'],
            ]);
        }

        $this->addSearch($builder, 'Номер, название или описание', 'Номер или текст задачи');
        $builder->add('status', EnumType::class, [
            'class' => TaskStatus::class,
            'choice_label' => static fn (TaskStatus $choice): string => $choice->getTitle(),
            'label' => 'Статус',
            'placeholder' => 'Все',
            'required' => false,
            'invalid_message' => 'Выберите значение из списка',
            'attr' => ['class' => 'status-input'],
        ]);
        $this->addSorting($builder, TaskFilterDto::SORT_FIELDS);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver
            ->setDefaults([
                'admin' => false,
                'location_ids' => [],
                'data_class' => TaskFilterDto::class,
                'attr' => ['class' => 'task-filter-form'],
            ])
            ->setAllowedTypes('admin', 'bool')
            ->setAllowedTypes('location_ids', ['null', 'int[]']);
    }
}
