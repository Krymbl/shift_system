<?php

declare(strict_types=1);

namespace App\Organization\Form\Filter;

use App\Common\Form\Filter\AbstractFilterType;
use App\Organization\Dto\Filter\PositionFilterDto;
use App\Organization\Form\Autocomplete\PositionAutocompleteType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class PositionFilterType extends AbstractFilterType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('positionId', PositionAutocompleteType::class, [
            'required' => false,
            'include_inactive' => true,
        ]);
        $this->addSearch($builder, 'Должность', 'Название должности');
        $this->addState($builder, 'Действующие', 'Архивные');
        $this->addSorting($builder, PositionFilterDto::SORT_FIELDS);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefaults([
            'data_class' => PositionFilterDto::class,
            'attr' => ['class' => 'position-filter-form'],
        ]);
    }
}
