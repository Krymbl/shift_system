<?php

declare(strict_types=1);

namespace App\Organization\Form\Fliter;

use App\Common\Form\AbstractFilterType;
use App\Organization\Dto\Fliter\EmployeeFilterDto;
use App\Organization\Enum\EmployeeSearchScope;
use App\Organization\Form\Autocomplete\EmployeeAutocompleteType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class EmployeeFilterType extends AbstractFilterType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('employeeId', EmployeeAutocompleteType::class, [
            'required' => false,
            'scope' => EmployeeSearchScope::ALL,
        ]);
        $this->addSearch($builder, 'Поиск по ФИО', 'Иванов Иван');
        $this->addState($builder, 'Работающие', 'Уволенные');
        $this->addSorting($builder, EmployeeFilterDto::SORT_FIELDS);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefaults([
            'data_class' => EmployeeFilterDto::class,
            'attr' => ['class' => 'employee-filter-form'],
        ]);
    }
}
