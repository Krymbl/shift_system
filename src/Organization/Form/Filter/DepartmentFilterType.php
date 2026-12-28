<?php

declare(strict_types=1);

namespace App\Organization\Form\Filter;

use App\Common\Form\Filter\AbstractFilterType;
use App\Organization\Dto\Filter\DepartmentFilterDto;
use App\Organization\Form\Autocomplete\DepartmentAutocompleteType;
use App\Organization\Form\Autocomplete\LocationAutocompleteType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class DepartmentFilterType extends AbstractFilterType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('locationId', LocationAutocompleteType::class, [
            'required' => false,
            'location_ids' => $options['location_ids'],
            'include_inactive' => true,
        ]);
        $builder->add('departmentId', DepartmentAutocompleteType::class, [
            'required' => false,
            'include_inactive' => true,
            'location_ids' => $options['location_ids'],
        ]);
        $this->addSearch($builder, 'Отдел или точка', 'Название отдела или точки');
        $this->addState($builder, 'Открытые', 'Закрытые');
        $this->addSorting($builder, DepartmentFilterDto::SORT_FIELDS);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver
            ->setDefaults([
                'location_ids' => [],
                'data_class' => DepartmentFilterDto::class,
                'attr' => ['class' => 'department-filter-form'],
            ])
            ->setAllowedTypes('location_ids', ['null', 'int[]']);
    }
}
