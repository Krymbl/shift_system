<?php

declare(strict_types=1);

namespace App\Payroll\Form;

use App\Common\Form\KopeckType;
use App\Identity\Entity\User;
use App\Organization\Enum\Autocomplete\EmployeeSearchScope;
use App\Organization\Form\Autocomplete\EmployeeAutocompleteType;
use App\Payroll\Dto\LedgerEntrySaveDto;
use App\Payroll\Enum\LedgerEntryType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class LedgerEntrySaveType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['mode'] === 'correction') {
            $builder
                ->add('type', EnumType::class, [
                    'class' => LedgerEntryType::class,
                    'choices' => [LedgerEntryType::CORRECTION_PLUS, LedgerEntryType::CORRECTION_MINUS],
                    'choice_label' => static fn (LedgerEntryType $type): string => $type->getTitle(),
                    'label' => 'Тип корректировки',
                    'attr' => [
                        'class' => 'type-input'
                    ],
                ]);
        }

        if (in_array($options['mode'], ['bonus', 'penalty'], true)) {
            $builder->add('employeeId', EmployeeAutocompleteType::class, [
                'actor' => $options['actor'],
                'location_ids' => $options['location_ids'],
                'scope' => EmployeeSearchScope::PAYROLL,
            ]);
        }

        $builder
            ->add('operationId', HiddenType::class, [
                'attr' => [
                    'class' => 'operation-id-input'
                ]
            ])
            ->add('amount', KopeckType::class, [
                'label' => 'Сумма, руб.',
                'attr' => ['class' => 'amount-input', 'placeholder' => '0,00'],
                'invalid_message' =>
                    'Введите положительную сумму в рублях с точностью до копеек в допустимом диапазоне',
            ])
            ->add('comment', TextareaType::class, [
                'label' => 'Основание',
                'attr' => ['class' => 'comment-input'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                'actor' => null,
                'data_class' => LedgerEntrySaveDto::class,
                'mode' => 'payout',
                'location_ids' => [],
                'attr' => [
                    'class' => 'ledger-entry-save-form'
                ],

            ])
            ->setAllowedTypes('actor', ['null', User::class])
            ->setAllowedTypes('location_ids', ['null', 'int[]'])
            ->setAllowedValues('mode', ['payout', 'bonus', 'penalty', 'correction']);
    }
}
