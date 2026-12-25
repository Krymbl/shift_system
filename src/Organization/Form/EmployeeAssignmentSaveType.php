<?php

declare(strict_types=1);

namespace App\Organization\Form;

use App\Common\Form\KopeckType;
use App\Identity\Entity\User;
use App\Organization\Dto\EmployeeAssignmentSaveDto;
use App\Organization\Form\Autocomplete\DepartmentAutocompleteType;
use App\Organization\Form\Autocomplete\EmployeeAutocompleteType;
use App\Organization\Form\Autocomplete\PositionAutocompleteType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class EmployeeAssignmentSaveType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var EmployeeAssignmentSaveDto|null $dto */
        $dto = $options['data'] ?? null;
        $displayOptions = [
            'mapped' => false,
            'disabled' => true,
            'required' => false,
        ];

        if ($options['mode'] === 'create') {
            $builder->add('employeeId', EmployeeAutocompleteType::class, [
                'actor' => $options['actor'],
                'invalid_message' => 'Выберите доступного сотрудника',
            ]);
        } else {
            $builder->add('employeeName', TextType::class, [
                'label' => 'Сотрудник',
                ...$displayOptions,
                'data' => $dto?->employeeName,
                'attr' => ['class' => 'employee-input'],
            ]);
        }

        if ($options['mode'] !== 'edit') {
            $builder
                ->add('positionId', PositionAutocompleteType::class, [
                    'invalid_message' => 'Выберите актуальную должность',
                ])
                ->add('departmentId', DepartmentAutocompleteType::class, [
                    'location_ids' => $options['location_ids'],
                    'invalid_message' => 'Выберите открытый отдел на действующей точке',
                ]);
        } else {
            $builder
                ->add('positionName', TextType::class, [
                    'label' => 'Должность',
                    ...$displayOptions,
                    'data' => $dto?->positionName,
                    'attr' => ['class' => 'position-input'],
                ])
                ->add('locationName', TextType::class, [
                    'label' => 'Точка',
                    ...$displayOptions,
                    'data' => $dto?->locationName,
                    'attr' => ['class' => 'location-input'],
                ])
                ->add('departmentName', TextType::class, [
                    'label' => 'Отдел',
                    ...$displayOptions,
                    'data' => $dto?->departmentName,
                    'attr' => ['class' => 'department-input'],
                ]);
        }

        $builder->add('hourlyRate', KopeckType::class, [
            'label' => 'Почасовая ставка, руб.',
            'invalid_message' => 'Введите ставку с точностью до копеек',
            'attr' => [
                'class' => 'hourly-rate-input',
                'placeholder' => 'Введите ставку',
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                'actor' => null,
                'data_class' => EmployeeAssignmentSaveDto::class,
                'mode' => 'edit',
                'location_ids' => [],
                'validation_groups' => static fn (Options $options): array =>
                    $options['mode'] !== 'edit'
                        ? ['Default', 'create']
                        : ['Default'],
                'attr' => [
                    'class' => 'employee-assignment-save-form',
                ],
            ])
            ->setAllowedTypes('actor', ['null', User::class])
            ->setAllowedTypes('location_ids', ['null', 'int[]'])
            ->setAllowedValues('mode', ['create', 'edit', 'transfer']);
    }
}
