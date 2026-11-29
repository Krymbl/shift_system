<?php

declare(strict_types=1);

namespace App\Organization\Form;

use App\Organization\Dto\LocationSaveDto;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class LocationSaveType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Название',
                'attr' => [
                    'class' => 'name-input',
                    'placeholder' => 'Введите название',
                ],
            ])
            ->add('address', TextType::class, [
                'label' => 'Адрес',
                'attr' => [
                    'class' => 'address-input',
                    'placeholder' => 'Введите адрес',
                ],
            ])
            ->add('phone', TextType::class, [
                'label' => 'Рабочий телефон',
                'required' => false,
                'attr' => [
                    'class' => 'phone-input',
                    'placeholder' => 'Введите номер телефона',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => LocationSaveDto::class,
            'attr' => [
                'class' => 'location-save-form',
            ],
        ]);
    }
}
