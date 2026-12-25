<?php

declare(strict_types=1);

namespace App\Catalog\Form\Filter;

use App\Catalog\Dto\Filter\ProductFilterDto;
use App\Catalog\Enum\ProductUnit;
use App\Catalog\Form\Autocomplete\ProductAutocompleteType;
use App\Common\Form\Filter\AbstractFilterType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ProductFilterType extends AbstractFilterType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('productId', ProductAutocompleteType::class, [
            'required' => false,
            'include_inactive' => true,
        ]);
        $this->addSearch($builder, 'Название или артикул', 'Например, масло');
        $this->addState($builder, 'Действующие', 'Архивные');
        $builder->add('unit', EnumType::class, [
            'class' => ProductUnit::class,
            'choice_label' => static fn (ProductUnit $choice): string => $choice->getTitle(),
            'label' => 'Единица измерения',
            'placeholder' => 'Все',
            'required' => false,
            'invalid_message' => 'Выберите значение из списка',
            'attr' => ['class' => 'unit-input'],
        ]);
        $this->addSorting($builder, ProductFilterDto::SORT_FIELDS);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefaults([
            'data_class' => ProductFilterDto::class,
            'attr' => ['class' => 'product-filter-form'],
        ]);
    }
}
