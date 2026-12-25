<?php

declare(strict_types=1);

namespace App\WorkOrder\Form\Filter;

use App\Common\Form\Filter\AbstractFilterType;
use App\Customer\Form\Autocomplete\ClientAutocompleteType;
use App\WorkOrder\Dto\Filter\WorkObjectFilterDto;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class WorkObjectFilterType extends AbstractFilterType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('clientId', ClientAutocompleteType::class, [
            'required' => false,
        ]);
        $this->addSearch($builder, 'Идентификатор или ФИО владельца', 'Идентификатор или фамилия');
        $this->addState($builder, 'Действующие', 'Архивные');
        $this->addSorting($builder, WorkObjectFilterDto::SORT_FIELDS);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefaults([
            'data_class' => WorkObjectFilterDto::class,
            'attr' => ['class' => 'work-object-filter-form'],
        ]);
    }
}
