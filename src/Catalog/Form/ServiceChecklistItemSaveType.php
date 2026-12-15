<?php

declare(strict_types=1);

namespace App\Catalog\Form;

use App\Catalog\Dto\ServiceChecklistItemSaveDto;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ServiceChecklistItemSaveType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('id', HiddenType::class, [
                'required' => false,
                'attr' => ['class' => 'id-input'],
                'invalid_message' => 'Некорректный ID пункта',
                'trim' => false,
            ])
            ->add('position', IntegerType::class, [
                'label' => 'Позиция',
                'invalid_message' => 'Введите целый номер позиции',
                'attr' => [
                    'readonly' => true,
                    'class' => 'position-input',
                ],
            ])
            ->add('text', TextType::class, [
                'label' => 'Текст',
                'attr' => [
                    'class' => 'text-input',
                    'placeholder' => 'Введите текст',
                    'minlength' => 3,
                    'maxlength' => 255,
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ServiceChecklistItemSaveDto::class,
            'attr' => [
                'class' => 'service-checklist-item-save-form'
            ],
        ]);
    }
}
