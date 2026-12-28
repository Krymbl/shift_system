<?php

declare(strict_types=1);

namespace App\Organization\Form\Filter;

use App\Common\Form\Filter\AbstractFilterType;
use App\Organization\Dto\Filter\EmployeeFilterDto;
use App\Organization\Enum\Autocomplete\EmployeeSearchScope;
use App\Organization\Form\Autocomplete\EmployeeAutocompleteType;
use App\Organization\Form\Autocomplete\LocationAutocompleteType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class EmployeeFilterType extends AbstractFilterType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('employeeId', EmployeeAutocompleteType::class, [
            'required' => false,
            'scope' => EmployeeSearchScope::ALL,
        ]);
        if ($options['super_admin']) {
            $builder->add('locationId', LocationAutocompleteType::class, [
                'label' => 'Точка действующего назначения',
                'required' => false,
                'location_ids' => null,
            ]);
        }
        $this->addSearch($builder, 'Поиск по ФИО', 'Иванов Иван');
        $this->addState($builder, 'Работающие', 'Уволенные');
        $this->addSorting($builder, EmployeeFilterDto::SORT_FIELDS);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefaults([
            'super_admin' => false,
            'data_class' => EmployeeFilterDto::class,
            'attr' => ['class' => 'employee-filter-form'],
        ])->setAllowedTypes('super_admin', 'bool');
    }
}
