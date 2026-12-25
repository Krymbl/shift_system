<?php

declare(strict_types=1);

namespace App\Organization\Form;

use App\Organization\Dto\DepartmentSaveDto;
use App\Organization\Form\Autocomplete\LocationAutocompleteType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class DepartmentSaveType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var DepartmentSaveDto|null $dto */
        $dto = $options['data'] ?? null;

        if ($options['mode'] === 'create') {
            $builder->add('locationId', LocationAutocompleteType::class, [
                'location_ids' => $options['location_ids'],
                'invalid_message' => 'Выберите открытую точку из списка',
            ]);
        } else {
            $builder->add('locationName', TextType::class, [
                'label' => 'Точка',
                'mapped' => false,
                'disabled' => true,
                'required' => false,
                'data' => $dto?->locationName,
                'attr' => ['class' => 'location-input'],
            ]);
        }

        $builder->add('name', TextType::class, [
            'label' => 'Название',
            'attr' => ['class' => 'name-input', 'maxlength' => 255],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                'data_class' => DepartmentSaveDto::class,
                'mode' => 'edit',
                'location_ids' => [],
                'validation_groups' => static fn (Options $options): array =>
                    $options['mode'] === 'create'
                        ? ['Default', 'create']
                        : ['Default'],
                'attr' => [
                    'class' => 'department-save-form',
                ],
            ])
            ->setAllowedTypes('location_ids', ['null', 'int[]'])
            ->setAllowedValues('mode', ['create', 'edit']);
    }
}
