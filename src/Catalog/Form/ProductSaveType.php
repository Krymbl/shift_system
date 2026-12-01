<?php

declare(strict_types=1);

namespace App\Catalog\Form;

use App\Catalog\Dto\ProductSaveDto;
use App\Catalog\Enum\ProductUnit;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ProductSaveType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Название',
                'attr' => [
                    'class' => 'name-input',
                    'placeholder' => 'Введите название',
                    'minLength' => 3,
                    'maxlength' => 255,
                ],
            ])
            ->add('description', TextType::class, [
                'label' => 'Описание',
                'required' => false,
                'attr' => [
                    'class' => 'description-input',
                    'placeholder' => 'Введите описание',
                    'maxlength' => 2000,
                ],
            ])
            ->add('price',  NumberType::class, [
                'label' => 'Цена',
                'attr' => [
                    'class' => 'price-input',
                    'placeholder' => 'Введите цену',
                    'min' => 0,
                ],
            ])
            ->add('unit',  EnumType::class, [
                'label' => 'Единица измерения',
                'class' => ProductUnit::class,
                'choice_label' => fn(ProductUnit $unit) => $unit->getTitle(),
                'placeholder' => '- Не выбрано -',
                'attr' => [
                    'class' => 'unit-input',
                ],
            ])
            ->add('article', TextType::class, [
                'label' => 'Артикуль',
                'required' => false,
                'attr' => [
                    'class' => 'article-input',
                    'placeholder' => 'Введите артикуль',
                ],
            ]);

    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ProductSaveDto::class,
            'attr' => [
                'class' => 'product-save-form',
            ],
        ]);
    }
}
