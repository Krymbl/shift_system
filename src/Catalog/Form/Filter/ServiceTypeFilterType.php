<?php

declare(strict_types=1);

namespace App\Catalog\Form\Filter;

use App\Catalog\Dto\Filter\ServiceTypeFilterDto;
use App\Catalog\Form\Autocomplete\ServiceTypeAutocompleteType;
use App\Common\Form\Filter\AbstractFilterType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ServiceTypeFilterType extends AbstractFilterType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('serviceTypeId', ServiceTypeAutocompleteType::class, [
            'required' => false,
            'include_inactive' => true,
        ]);
        $this->addSearch($builder, 'Название или описание', 'Например, диагностика');
        $this->addState($builder, 'Действующие', 'Архивные');
        $this->addSorting($builder, ServiceTypeFilterDto::SORT_FIELDS);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefaults([
            'data_class' => ServiceTypeFilterDto::class,
            'attr' => ['class' => 'service-type-filter-form'],
        ]);
    }
}
