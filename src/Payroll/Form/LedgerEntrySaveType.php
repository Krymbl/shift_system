<?php

declare(strict_types=1);

namespace App\Payroll\Form;

use App\Common\Form\KopeckType;
use App\Organization\Entity\Employee;
use App\Payroll\Dto\LedgerEntrySaveDto;
use App\Payroll\Entity\LedgerEntry;
use App\Payroll\Enum\LedgerEntryType;
use App\Payroll\Repository\LedgerEntryRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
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
            $builder->add('employee', EntityType::class, [
                'class' => Employee::class,
                'choices' => $options['employees'],
                'choice_label' => static fn (Employee $employee): string => $employee->getUser()->getFullName(),
                'label' => 'Сотрудник',
                'attr' => [
                    'class' => 'employee-input'
                ],
            ]);
        }

        if ($options['mode'] === 'correction') {
            $builder->add('correctedEntry', EntityType::class, [
                'class' => LedgerEntry::class,
                'query_builder' => static fn (LedgerEntryRepository $repository): QueryBuilder =>
                    $repository->createListByEmployeeQueryBuilder($options['data']->employee),
                'choice_label' => static fn (LedgerEntry $entry): string => sprintf(
                    '№ %d · %s · %s ₽',
                    $entry->getId(),
                    $entry->getType()->getTitle(),
                    $entry->getFormattedAmount()
                ),
                'required' => false,
                'label' => 'Исправляемая запись',
                'attr' => [
                    'class' => 'corrected-entry-input'
                ],
                'placeholder' => 'Без привязки к записи',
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
                'invalid_message' => 'Введите положительную сумму в рублях с точностью до копеек в допустимом диапазоне',
            ])
            ->add('comment', TextareaType::class, [
                'label' => 'Основание',
                'attr' => ['class' => 'comment-input'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => LedgerEntrySaveDto::class,
            'mode' => 'payout',
            'employees' => [],
            'attr' => [
                'class' => 'ledger-entry-save-form'
            ],

        ]);
        $resolver->setAllowedValues('mode', ['payout', 'bonus', 'penalty', 'correction']);
    }
}
