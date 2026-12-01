<?php

declare(strict_types=1);

namespace App\Organization\Form;

use App\Identity\Entity\User;
use App\Organization\Dto\EmployeeAssignmentSaveDto;
use App\Organization\Entity\Department;
use App\Organization\Entity\Employee;
use App\Organization\Entity\Position;
use App\Organization\Repository\EmployeeRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class EmployeeAssignmentSaveType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['mode'] === 'create') {
            $builder
                ->add('employee', EntityType::class, [
                    'class' => Employee::class,
                    'choice_label' => static fn(User $user): string => $user->getFullName(),
                    'label' => 'Сотрудник',
                    'placeholder' => 'Выберите сотрудника',
                    'invalid_message' => 'Выберите неуволенного сотрудника',
                    'query_builder' => static fn(EmployeeRepository $repository): QueryBuilder => $repository
                        ->createQueryBuilder('e')
                        ->innerJoin('e.user', 'u')
                        ->where('e.firedAt IS NULL')
                        ->orderBy('u.lastName', 'ASC')
                        ->addOrderBy('u.firstName', 'ASC'),
                ])
                ->add('position', EntityType::class, [
                    'class' => Position::class,
                    'choice_label' => 'name',
                    'label' => 'Должность',
                    'placeholder' => 'Выберите должность',
                    'invalid_message' => 'Выберите аткуальную должность',
                    'query_builder' => static fn(EmployeeRepository $repository): QueryBuilder => $repository
                        ->createQueryBuilder('p')
                        ->where('p.archivedAt IS NULL')
                        ->orderBy('u.name', 'ASC'),
                ])
                ->add('department', EntityType::class, [
                    'class' => Department::class,
                    'choice_label' => 'Отдел',
                    'label' => 'Должность',
                    'placeholder' => 'Выберите должность',
                    'invalid_message' => 'Выберите аткуальную должность',
                    'query_builder' => static fn(EmployeeRepository $repository): QueryBuilder => $repository
                        ->createQueryBuilder('p')
                        ->where('p.archivedAt IS NULL')
                        ->orderBy('u.name', 'ASC'),
                ]);
        }

        $builder->add('hourlyRate', NumberType::class, [
            'label' => 'Почасовая ставка',
            'attr' => [
                'class' => 'hourlyRate-input',
                'placeholder' => 'Введите ставку',
                'min' => 0,
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => EmployeeAssignmentSaveDto::class,
            'mode' => 'edit',
            'validation_groups' => static fn (Options $options): array =>
            $options['mode'] === 'create'
                ? ['Default', 'create']
                : ['Default'],
            'attr' => [
                'class' => 'employee-assigment-save-form',
            ],
        ]);
        $resolver->setAllowedValues('mode', ['create', 'edit']);
    }
}
