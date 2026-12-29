<?php

declare(strict_types=1);

namespace App\Shift\Form\Filter;

use App\Common\Form\Filter\AbstractFilterType;
use App\Organization\Enum\Autocomplete\EmployeeSearchScope;
use App\Organization\Form\Autocomplete\EmployeeAutocompleteType;
use App\Organization\Form\Autocomplete\LocationAutocompleteType;
use App\Shift\Dto\Filter\ShiftFilterDto;
use App\Shift\Enum\ShiftStatus;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ShiftFilterType extends AbstractFilterType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['admin']) {
            $builder->add('locationId', LocationAutocompleteType::class, [
                'required' => false,
                'location_ids' => $options['location_ids'],
                'include_inactive' => true,
            ]);
            $builder->add('employeeId', EmployeeAutocompleteType::class, [
                'required' => false,
                'scope' => EmployeeSearchScope::SHIFTS,
                'location_ids' => $options['location_ids'],
            ]);
        }
        $this->addSearch($builder, 'Номер, точка, отдел или должность', 'Номер смены или название');
        $this->addStatus($builder, ShiftStatus::class);
        if ($options['admin']) {
            $builder->add('free', CheckboxType::class, [
                'label' => 'Только свободные сотрудники',
                'required' => false,
            ]);
        }
        $this->addSorting($builder, ShiftFilterDto::SORT_FIELDS);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver
            ->setDefaults([
                'data_class' => ShiftFilterDto::class,
                'attr' => ['class' => 'shift-filter-form'],
                'admin' => false,
                'location_ids' => [],
            ])
            ->setAllowedTypes('admin', 'bool')
            ->setAllowedTypes('location_ids', ['null', 'int[]']);
    }
}
