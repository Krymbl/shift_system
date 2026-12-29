<?php

declare(strict_types=1);

namespace App\Payroll\Form\Filter;

use App\Common\Form\Filter\AbstractFilterType;
use App\Organization\Enum\Autocomplete\EmployeeSearchScope;
use App\Organization\Form\Autocomplete\EmployeeAutocompleteType;
use App\Payroll\Dto\Filter\LedgerEntryFilterDto;
use App\Payroll\Enum\LedgerEntryType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class LedgerEntryFilterType extends AbstractFilterType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['all_employees']) {
            $builder->add('employeeId', EmployeeAutocompleteType::class, [
                'required' => false,
                'scope' => EmployeeSearchScope::ALL,
            ]);
        }

        $this->addSearch($builder, 'Номер или комментарий', 'Номер записи или текст');
        $builder->add('type', EnumType::class, [
            'class' => LedgerEntryType::class,
            'choice_label' => static fn (LedgerEntryType $choice): string => $choice->getTitle(),
            'label' => 'Тип записи',
            'placeholder' => 'Все',
            'required' => false,
            'invalid_message' => 'Выберите значение из списка',
            'attr' => ['class' => 'type-input'],
        ]);
        $this->addSorting($builder, LedgerEntryFilterDto::SORT_FIELDS);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefaults([
            'all_employees' => false,
            'data_class' => LedgerEntryFilterDto::class,
            'attr' => ['class' => 'ledger-entry-filter-form'],
        ]);
        $resolver->setAllowedTypes('all_employees', 'bool');
    }
}
