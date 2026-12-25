<?php

declare(strict_types=1);

namespace App\Common\Form\Filter;

use App\Common\Dto\Filter\AbstractFilterDto;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\SearchType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

abstract class AbstractFilterType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'method' => 'GET',
            'csrf_protection' => false,
        ]);
    }

    protected function addSearch(FormBuilderInterface $builder, string $label, string $placeholder): void
    {
        $builder->add('search', SearchType::class, [
            'label' => $label,
            'required' => false,
            'attr' => [
                'class' => 'search-input',
                'placeholder' => $placeholder,
                'maxlength' => AbstractFilterDto::SEARCH_MAX_LENGTH,
            ],
        ]);
    }

    protected function addState(FormBuilderInterface $builder, string $active, string $inactive): void
    {
        $builder->add('active', ChoiceType::class, [
            'label' => 'Состояние',
            'required' => false,
            'placeholder' => 'Все',
            'choices' => [$active => true, $inactive => false],
            'invalid_message' => 'Выберите состояние из списка',
            'attr' => ['class' => 'active-input'],
        ]);
    }

    /** @param array<string, string> $fields */
    protected function addSorting(FormBuilderInterface $builder, array $fields): void
    {
        $builder->add('sort', SortingType::class, [
            'fields' => $fields,
        ]);
    }
}
