<?php

declare(strict_types=1);

namespace App\Shift\Form\Filter;

use App\Common\Form\Filter\AbstractFilterType;
use App\Organization\Enum\Autocomplete\EmployeeSearchScope;
use App\Organization\Form\Autocomplete\EmployeeAutocompleteType;
use App\Shift\Dto\Filter\ShiftFilterDto;
use App\Shift\Enum\ShiftStatus;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ShiftFilterType extends AbstractFilterType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['admin']) {
            $builder->add('employeeId', EmployeeAutocompleteType::class, [
                'required' => false,
                'scope' => EmployeeSearchScope::SHIFTS,
                'location_ids' => $options['location_ids'],
            ]);
        }
        $this->addSearch($builder, 'Номер, точка, отдел или должность', 'Номер смены или название');
        $builder->add('status', EnumType::class, [
            'class' => ShiftStatus::class,
            'choice_label' => static fn (ShiftStatus $choice): string => $choice->getTitle(),
            'label' => 'Статус',
            'placeholder' => 'Все',
            'required' => false,
            'invalid_message' => 'Выберите значение из списка',
            'attr' => ['class' => 'status-input'],
        ]);
        $this->addSorting($builder, ShiftFilterDto::SORT_FIELDS);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver
            ->setDefaults([
                'data_class' => ShiftFilterDto::class,
                'attr' => ['class' => 'shift-filter-form'],
                'admin' => false,
                'location_ids' => [],
            ])
            ->setAllowedTypes('admin', 'bool')
            ->setAllowedTypes('location_ids', ['null', 'int[]']);
    }
}
