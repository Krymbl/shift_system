<?php

declare(strict_types=1);

namespace App\Payroll\Form\Filter;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class CorrectionFilterType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('date', DateType::class, [
                'label' => 'Дата',
                'required' => false,
                'invalid_message' => 'Некорректная дата',
                'input' => 'datetime_immutable',
                'widget' => 'single_text',
                'attr' => ['class' => 'date-input'],
            ])
            ->add('entryId', TextType::class, [
                'label' => 'Номер записи за любую дату',
                'required' => false,
                'invalid_message' => 'Некорректный номер записи',
                'attr' => ['class' => 'entry-id-input', 'inputmode' => 'numeric', 'pattern' => '[0-9]+'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'method' => 'GET',
            'csrf_protection' => false,
            'allow_extra_fields' => true,
            'attr' => ['class' => 'ledger-entry-filter-form'],
        ]);
    }
}
