<?php

declare(strict_types=1);

namespace App\Identity\Form;

use App\Common\Form\SortingType;
use App\Identity\Dto\UserFilterDto;
use App\Identity\Form\Autocomplete\UserAutocompleteType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\SearchType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class UserFilterType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('userId', UserAutocompleteType::class, [
                'required' => false,
            ])
            ->add('search', SearchType::class, [
                'label' => 'Поиск по ФИО',
                'required' => false,
                'attr' => [
                    'class' => 'search-input',
                    'placeholder' => 'Например, Иванов Иван',
                    'maxlength' => UserFilterDto::SEARCH_MAX_LENGTH,
                ],
            ])
            ->add('active', ChoiceType::class, [
                'label' => 'Состояние учётной записи',
                'required' => false,
                'placeholder' => 'Все',
                'choices' => [
                    'Активные' => true,
                    'Деактивированные' => false,
                ],
                'invalid_message' => 'Выберите состояние учётной записи',
                'attr' => ['class' => 'active-input'],
            ])
            ->add('sort', SortingType::class, [
                'fields' => [
                    'lastName' => 'Фамилия',
                    'firstName' => 'Имя',
                    'email' => 'Почта',
                    'phone' => 'Телефон',
                    'createdAt' => 'Дата создания',
                    'deactivatedAt' => 'Дата деактивации',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => UserFilterDto::class,
            'method' => 'GET',
            'csrf_protection' => false,
            'attr' => ['class' => 'user-filter-form'],
        ]);
    }
}
