<?php

declare(strict_types=1);

namespace App\Organization\Form\Filter;

use App\Common\Form\Filter\AbstractFilterType;
use App\Organization\Dto\Filter\LocationFilterDto;
use App\Organization\Form\Autocomplete\LocationAutocompleteType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class LocationFilterType extends AbstractFilterType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('locationId', LocationAutocompleteType::class, [
            'required' => false,
            'include_inactive' => true,
            'location_ids' => $options['location_ids'],
        ]);
        $this->addSearch($builder, 'Название или адрес', 'Название точки или улица');
        $this->addState($builder, 'Открытые', 'Закрытые');
        $this->addSorting($builder, LocationFilterDto::SORT_FIELDS);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver
            ->setDefaults([
                'location_ids' => [],
                'data_class' => LocationFilterDto::class,
                'attr' => ['class' => 'location-filter-form'],
            ])
            ->setAllowedTypes('location_ids', ['null', 'int[]']);
    }
}
