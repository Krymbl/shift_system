<?php

declare(strict_types=1);

namespace App\Common\Form;

use App\Common\Util\MoneyFormatter;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class KopeckType extends AbstractType
{
    public function getParent(): string
    {
        return TextType::class;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new CallbackTransformer(
            static fn (?int $amount): string => $amount === null
                ? ''
                : MoneyFormatter::format($amount, group: false),

            static function (?string $value): ?int {
                if ($value === null || $value === '') {
                    return null;
                }

                try {
                    return MoneyFormatter::parse($value);
                } catch (\InvalidArgumentException $e) {
                    throw new TransformationFailedException(
                        $e->getMessage(),
                        previous: $e,
                    );
                }
            },
        ));
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['attr']['inputmode'] = 'decimal';
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('invalid_message', 'Введите сумму в рублях с точностью до копеек');
    }
}
