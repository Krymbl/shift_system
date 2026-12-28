<?php

declare(strict_types=1);

namespace App\Common\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

final class ChecklistItemSaveType extends AbstractType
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
                    'hidden' => true,
                    'class' => 'position-input',
                ],
            ])
            ->add('text', TextType::class, [
                'label' => 'Текст пункта',
                'label_attr' => ['class' => 'visually-hidden'],
                'attr' => [
                    'class' => 'text-input form-control-sm',
                    'placeholder' => 'Введите текст пункта',
                    'minlength' => 3,
                    'maxlength' => 255,
                ],
            ]);
    }
}
