<?php

declare(strict_types=1);

namespace App\Payroll\Form;

use App\Common\Form\Listener\MoneyPrecisionListener;
use App\Organization\Entity\Employee;
use App\Organization\Repository\EmployeeRepository;
use App\Payroll\Dto\LedgerEntrySaveDto;
use App\Payroll\Entity\LedgerEntry;
use App\Payroll\Enum\LedgerEntryType;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormEvents;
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

        if ($options['mode'] !== 'payout') {
            $builder->add('employee', EntityType::class, [
                'class' => Employee::class,
                'choice_label' => static fn (Employee $employee): string => $employee->getUser()->getFullName(),
                'query_builder' => static fn (EmployeeRepository $repository): QueryBuilder =>
                    $repository->createQueryBuilder('e')
                        ->innerJoin('e.user', 'u')
                        ->addSelect('u')
                        ->orderBy('u.lastName', 'ASC')
                        ->addOrderBy('u.firstName', 'ASC'),
                'label' => 'Сотрудник',
                'attr' => [
                    'class' => 'employee-input'
                ],
            ]);
        }

        if ($options['mode'] === 'correction') {
            $builder->add('correctedEntry', EntityType::class, [
                'class' => LedgerEntry::class,
                'choice_label' => 'id',
                'required' => false,
                'label' => 'Исправляемая запись',
                'attr' => [
                    'class' => 'corrected-entry-input'
                ],
                'placeholder' => 'Без привязки к записи',
            ]);
        }

        $builder
            ->add('amount', MoneyType::class, [
                'label' => 'Сумма, руб.',
                'currency' => 'RUB',
                'divisor' => 100,
                'input' => 'integer',
                'scale' => 2,
                'html5' => true,
                'attr' => [
                    'class' => 'amount-input',
                    'min' => '0.01',
                    'step' => '0.01'
                ],
                'invalid_message' => 'Введите сумму с точностью до копеек',
            ])
            ->add('comment', TextareaType::class, [
                'label' => 'Основание',
                'attr' => ['class' => 'comment-input'],
            ]);

        $builder->get('amount')->addEventListener(FormEvents::PRE_SUBMIT, new MoneyPrecisionListener());
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => LedgerEntrySaveDto::class,
            'mode' => 'payout',
            'attr' => [
                'class' => 'ledger-entry-save-form'
            ],

        ]);
        $resolver->setAllowedValues('mode', ['payout', 'bonus', 'penalty', 'correction']);
    }
}
