<?php

declare(strict_types=1);

namespace App\Organization\Form\Filter;

use App\Common\Form\Filter\AbstractFilterType;
use App\Organization\Dto\Filter\EmployeeAssignmentFilterDto;
use App\Organization\Enum\Autocomplete\EmployeeSearchScope;
use App\Organization\Form\Autocomplete\DepartmentAutocompleteType;
use App\Organization\Form\Autocomplete\EmployeeAutocompleteType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class EmployeeAssignmentFilterType extends AbstractFilterType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('departmentId', DepartmentAutocompleteType::class, [
            'required' => false,
            'location_ids' => $options['location_ids'],
            'include_inactive' => true,
        ]);
        $builder->add('employeeId', EmployeeAutocompleteType::class, [
            'required' => false,
            'scope' => EmployeeSearchScope::ASSIGNMENTS,
            'location_ids' => $options['location_ids'],
        ]);
        $this->addSearch($builder, 'Сотрудник, точка, отдел или должность', 'Иванов механик');
        $this->addState($builder, 'Незавершённые', 'Завершённые');
        $this->addSorting($builder, EmployeeAssignmentFilterDto::SORT_FIELDS);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver
            ->setDefaults([
                'data_class' => EmployeeAssignmentFilterDto::class,
                'attr' => ['class' => 'employee-assignment-filter-form'],
                'location_ids' => [],
            ])
            ->setAllowedTypes('location_ids', ['null', 'int[]']);
    }
}
