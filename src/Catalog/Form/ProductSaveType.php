<?php

declare(strict_types=1);

namespace App\Catalog\Form;

use App\Catalog\Dto\ProductSaveDto;
use App\Catalog\Enum\ProductUnit;
use App\Common\Form\Listener\MoneyPrecisionListener;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvents;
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
                    'minlength' => 3,
                    'maxlength' => 255,
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Описание',
                'required' => false,
                'attr' => [
                    'class' => 'description-input',
                    'placeholder' => 'Введите описание',
                    'maxlength' => 2000,
                ],
            ])
            ->add('price', MoneyType::class, [
                'currency' => 'RUB',
                'divisor' => 100,
                'input' => 'integer',
                'scale' => 2,
                'html5' => true,
                'label' => 'Цена за единицу, руб.',
                'invalid_message' => 'Введите сумму с точностью до копеек',
                'attr' => [
                    'class' => 'price-input',
                    'placeholder' => 'Введите цену в рублях',
                    'min' => 0,
                    'max' => 100000,
                    'step' => 0.01,
                ],
            ])
            ->add('unit', EnumType::class, [
                'label' => 'Единица измерения',
                'class' => ProductUnit::class,
                'choice_label' => static fn (ProductUnit $unit): string => $unit->getTitle(),
                'placeholder' => '- Не выбрано -',
                'attr' => [
                    'class' => 'unit-input',
                ],
            ])
            ->add('article', TextType::class, [
                'label' => 'Артикул',
                'required' => false,
                'attr' => [
                    'class' => 'article-input',
                    'placeholder' => 'Введите артикул',
                ],
            ]);

        $builder->get('price')->addEventListener(FormEvents::PRE_SUBMIT, new MoneyPrecisionListener());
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
