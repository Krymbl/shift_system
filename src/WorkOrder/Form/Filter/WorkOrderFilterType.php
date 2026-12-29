<?php

declare(strict_types=1);

namespace App\WorkOrder\Form\Filter;

use App\Common\Form\Filter\AbstractFilterType;
use App\Customer\Form\Autocomplete\ClientAutocompleteType;
use App\Organization\Form\Autocomplete\LocationAutocompleteType;
use App\WorkOrder\Dto\Filter\WorkOrderFilterDto;
use App\WorkOrder\Enum\WorkOrderStatus;
use App\WorkOrder\Form\Autocomplete\WorkObjectAutocompleteType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class WorkOrderFilterType extends AbstractFilterType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['admin']) {
            $builder->add('paid', ChoiceType::class, [
                'label' => 'Оплата',
                'required' => false,
                'placeholder' => 'Все',
                'choices' => ['Ожидают оплаты' => false, 'Оплаченные' => true],
                'invalid_message' => 'Выберите состояние оплаты',
            ]);
            $builder->add('locationId', LocationAutocompleteType::class, [
                'required' => false,
                'location_ids' => $options['location_ids'],
                'include_inactive' => true,
            ]);
            $builder->add('workObjectId', WorkObjectAutocompleteType::class, [
                'required' => false,
                'include_inactive' => true,
            ]);
            $builder->add('clientId', ClientAutocompleteType::class, [
                'required' => false,
            ]);
        }
        $this->addSearch($builder, 'Номер или точка', 'Номер заказа или название точки');
        $this->addStatus($builder, WorkOrderStatus::class);
        $this->addSorting($builder, WorkOrderFilterDto::SORT_FIELDS);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver
            ->setDefaults([
                'data_class' => WorkOrderFilterDto::class,
                'attr' => ['class' => 'work-order-filter-form'],
                'admin' => false,
                'location_ids' => [],
            ])
            ->setAllowedTypes('admin', 'bool')
            ->setAllowedTypes('location_ids', ['null', 'int[]']);
    }
}
