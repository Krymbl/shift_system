<?php

declare(strict_types=1);

namespace App\Task\Form\Filter;

use App\Common\Form\Filter\AbstractFilterType;
use App\Organization\Enum\Autocomplete\EmployeeSearchScope;
use App\Organization\Form\Autocomplete\EmployeeAutocompleteType;
use App\Organization\Form\Autocomplete\LocationAutocompleteType;
use App\Task\Dto\Filter\TaskFilterDto;
use App\Task\Enum\TaskProgress;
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
            $builder->add('employeeId', EmployeeAutocompleteType::class, [
                'required' => false,
                'location_ids' => $options['location_ids'],
                'scope' => EmployeeSearchScope::SHIFTS,
            ]);
            $builder->add('locationId', LocationAutocompleteType::class, [
                'required' => false,
                'location_ids' => $options['location_ids'],
                'include_inactive' => true,
            ]);
            $builder->add('taskId', TaskAutocompleteType::class, [
                'required' => false,
                'location_ids' => $options['location_ids'],
            ]);
            $builder->add('progress', EnumType::class, [
                'label' => 'Выполнение',
                'required' => false,
                'placeholder' => 'Все задачи',
                'class' => TaskProgress::class,
                'choice_label' => 'title',
                'invalid_message' => 'Выберите значение из списка',
            ]);
        }

        $this->addSearch($builder, 'Номер, название или описание', 'Номер или текст задачи');
        $this->addStatus($builder, TaskStatus::class);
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
