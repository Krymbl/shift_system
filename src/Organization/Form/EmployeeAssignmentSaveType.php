<?php

declare(strict_types=1);

namespace App\Organization\Form;

use App\Common\Form\KopeckType;
use App\Organization\Dto\EmployeeAssignmentSaveDto;
use App\Organization\Entity\Department;
use App\Organization\Entity\Employee;
use App\Organization\Entity\Position;
use App\Organization\Repository\DepartmentRepository;
use App\Organization\Repository\EmployeeRepository;
use App\Organization\Repository\PositionRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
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
        $locationIds = $options['location_ids'];
        $displayOptions = [
            'mapped' => false,
            'disabled' => true,
            'required' => false,
        ];

        if ($options['mode'] === 'create') {
            $builder->add('employee', EntityType::class, [
                'attr' => ['class' => 'employee-input'],
                'class' => Employee::class,
                'choice_label' => static fn (Employee $employee): string => $employee->getUser()->getFullName(),
                'label' => 'Сотрудник',
                'placeholder' => 'Выберите сотрудника',
                'invalid_message' => 'Выберите неуволенного сотрудника',
                'query_builder' => static fn (EmployeeRepository $repository): QueryBuilder =>
                    $repository->createListQueryBuilder($locationIds, onlyActive: true),
            ]);
        } else {
            $builder->add('employee', TextType::class, [
                'label' => 'Сотрудник',
                ...$displayOptions,
                'data' => $dto?->employee?->getUser()->getFullName(),
                'attr' => ['class' => 'employee-input'],
            ]);
        }

        if ($options['mode'] !== 'edit') {
            $builder
                ->add('position', EntityType::class, [
                    'attr' => ['class' => 'position-input'],
                    'class' => Position::class,
                    'choice_label' => 'name',
                    'label' => 'Должность',
                    'placeholder' => 'Выберите должность',
                    'invalid_message' => 'Выберите актуальную должность',
                    'query_builder' => static fn (PositionRepository $repository): QueryBuilder =>
                        $repository->createActiveListQueryBuilder(),
                ])
                ->add('department', EntityType::class, [
                    'attr' => ['class' => 'department-input'],
                    'class' => Department::class,
                    'choice_label' =>
                        static fn (Department $department): string
                            => $department->getLocation()->getName() . ' - ' . $department->getName(),
                    'label' => 'Отдел',
                    'placeholder' => 'Выберите отдел',
                    'invalid_message' => 'Выберите открытый отдел на действующей точке',
                    'query_builder' => static fn (DepartmentRepository $repository): QueryBuilder =>
                        $repository->createOpenListQueryBuilder($locationIds),
                ]);
        } else {
            $builder
                ->add('position', TextType::class, [
                    'label' => 'Должность',
                    ...$displayOptions,
                    'data' => $dto?->position?->getName(),
                    'attr' => ['class' => 'position-input'],
                ])
                ->add('location', TextType::class, [
                    'label' => 'Точка',
                    ...$displayOptions,
                    'data' => $dto?->department?->getLocation()->getName(),
                    'attr' => ['class' => 'location-input'],
                ])
                ->add('department', TextType::class, [
                    'label' => 'Отдел',
                    ...$displayOptions,
                    'data' => $dto?->department?->getName(),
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
        $resolver->setDefaults([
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
        ]);
        $resolver->setAllowedTypes('location_ids', ['null', 'int[]']);
        $resolver->setAllowedValues('mode', ['create', 'edit', 'transfer']);
    }
}
