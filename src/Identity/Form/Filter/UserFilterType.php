<?php

declare(strict_types=1);

namespace App\Identity\Form\Filter;

use App\Common\Form\Filter\AbstractFilterType;
use App\Identity\Dto\Filter\UserFilterDto;
use App\Identity\Form\Autocomplete\UserAutocompleteType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class UserFilterType extends AbstractFilterType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('userId', UserAutocompleteType::class, ['required' => false]);
        $this->addSearch($builder, 'Поиск по почте', 'Например, ivanov@mail.ru');
        $this->addState($builder, 'Не деактивированные', 'Деактивированные');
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
