<?php

declare(strict_types=1);

namespace App\WorkOrder\Form;

use App\Customer\Form\Autocomplete\ClientAutocompleteType;
use App\WorkOrder\Dto\WorkObjectSaveDto;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class WorkObjectSaveType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['can_select_owner']) {
            $builder->add('clientId', ClientAutocompleteType::class, [
                'label' => 'Владелец',
            ]);
        } else {
            $dto = $options['data'];
            $builder->add('clientName', TextType::class, [
                'attr' => ['class' => 'client-input'],
                'label' => 'Владелец',
                'mapped' => false,
                'disabled' => true,
                'required' => false,
                'data' => $dto->clientName,
            ]);
        }

        $builder->add('identifier', TextType::class, [
            'attr' => ['class' => 'identifier-input'],
            'label' => 'Номер объекта',
            'required' => false,
        ]);
        foreach (['brand' => 'Марка', 'model' => 'Модель', 'year' => 'Год', 'vin' => 'VIN'] as $name => $label) {
            $builder->add($name, TextType::class, [
                'attr' => ['class' => $name . '-input'],
                'property_path' => 'attributes[' . $name . ']',
                'label' => $label,
                'required' => false,
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setRequired('can_select_owner')
            ->setAllowedTypes('can_select_owner', 'bool')
            ->setDefaults([
                'attr' => ['class' => 'work-object-save-form'],
                'data_class' => WorkObjectSaveDto::class,
            ]);
    }
}
