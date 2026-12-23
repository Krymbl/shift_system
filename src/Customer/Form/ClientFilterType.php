<?php

declare(strict_types=1);

namespace App\Customer\Form;

use App\Common\Form\AbstractFilterType;
use App\Customer\Dto\ClientFilterDto;
use App\Customer\Form\Autocomplete\ClientAutocompleteType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ClientFilterType extends AbstractFilterType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('clientId', ClientAutocompleteType::class, [
            'required' => false,
        ]);
        $this->addSearch($builder, 'Поиск по ФИО', 'Иванов Иван');
        $this->addState($builder, 'С активной учётной записью', 'С отключённой учётной записью');
        $this->addSorting($builder, ClientFilterDto::SORT_FIELDS);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefaults([
            'data_class' => ClientFilterDto::class,
            'attr' => ['class' => 'client-filter-form'],
        ]);
    }
}
