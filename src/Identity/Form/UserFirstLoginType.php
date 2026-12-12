<?php

declare(strict_types=1);

namespace App\Identity\Form;

use App\Identity\Dto\UserFirstLoginDto;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class UserFirstLoginType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add(
                'email',EmailType::class, [
                    'label' => 'Почта',
                    'attr' => [
                        'class' => 'email-input'
                    ]
            ])
            ->add('code', PasswordType::class, [
                'label' => 'Код приглашения',
                'attr' => [
                    'class' => 'code-input'
                ]
            ])
            ->add('password', RepeatedType::class, [
                'type' => PasswordType::class,
                'invalid_message' => 'Пароли не совпадают',
                'first_options' => ['label' => 'Новый пароль'],
                'second_options' => ['label' => 'Повторите пароль'],
                'options' => [
                    'attr' => [
                        'minlength' => 8,
                        'maxlength' => 100,
                        'class' => 'new-password-input',
                        'placeholder' => 'Новый пароль'
                    ],
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => UserFirstLoginDto::class,
            'attr' => [
                'class' => 'first-login-form'
            ]
        ]);
    }
}
