<?php

declare(strict_types=1);

namespace App\Common\Form\Filter;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class SortingType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        foreach ($options['fields'] as $field => $label) {
            $builder->add($field, ChoiceType::class, [
                'label' => $label,
                'required' => false,
                'placeholder' => 'Не учитывать',
                'choices' => [
                    'По возрастанию' => 'ASC',
                    'По убыванию' => 'DESC',
                ],
                'invalid_message' => 'Выберите направление сортировки',
                'attr' => ['class' => 'sort-input'],
            ]);
        }

        $builder->addModelTransformer(new CallbackTransformer(
            static fn (?array $directions): array => $directions ?? [],
            static fn (?array $directions): array => array_filter($directions ?? []),
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setRequired('fields')
            ->setAllowedTypes('fields', 'string[]')
            ->setDefaults([
                'label' => 'Сортировка в порядке приоритета',
                'required' => false,
                'empty_data' => [],
                'attr' => ['class' => 'sort-fields'],
            ]);
    }
}
