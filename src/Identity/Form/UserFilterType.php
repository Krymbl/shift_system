<?php

declare(strict_types=1);

namespace App\Identity\Form;

use App\Common\Form\AbstractFilterType;
use App\Identity\Dto\UserFilterDto;
use App\Identity\Form\Autocomplete\UserAutocompleteType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class UserFilterType extends AbstractFilterType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('userId', UserAutocompleteType::class, ['required' => false]);
        $this->addSearch($builder, 'Поиск по ФИО', 'Например, Иванов Иван');
        $this->addState($builder, 'Активные', 'Деактивированные');
        $this->addSorting($builder, UserFilterDto::SORT_FIELDS);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefaults([
            'data_class' => UserFilterDto::class,
            'attr' => ['class' => 'user-filter-form'],
        ]);
    }
}
