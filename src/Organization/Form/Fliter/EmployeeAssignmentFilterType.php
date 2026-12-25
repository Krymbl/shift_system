<?php

declare(strict_types=1);

namespace App\Organization\Form\Fliter;

use App\Common\Form\AbstractFilterType;
use App\Organization\Dto\Fliter\EmployeeAssignmentFilterDto;
use App\Organization\Enum\EmployeeSearchScope;
use App\Organization\Form\Autocomplete\EmployeeAutocompleteType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class EmployeeAssignmentFilterType extends AbstractFilterType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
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
