<?php

declare(strict_types=1);

namespace App\Organization\Form;

use App\Organization\Dto\DepartmentSaveDto;
use App\Organization\Entity\Location;
use App\Organization\Repository\LocationRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class DepartmentSaveType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['mode'] === 'create') {
            $builder->add('location', EntityType::class, [
                'class' => Location::class,
                'choice_label' => 'name',
                'label' => 'Точка',
                'placeholder' => 'Выберите точку',
                'invalid_message' => 'Выберите открытую точку из списка',
                'query_builder' => static fn (LocationRepository $repository): QueryBuilder => $repository
                    ->createQueryBuilder('l')
                    ->where('l.closedAt IS NULL')
                    ->orderBy('l.name', 'ASC'),
            ]);
        }

        $builder->add('name', TextType::class, [
            'label' => 'Название',
            'attr' => ['maxlength' => 255],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => DepartmentSaveDto::class,
            'mode' => 'edit',
            'validation_groups' => static fn (Options $options): array =>
            $options['mode'] === 'create'
                ? ['Default', 'create']
                : ['Default'],
            'attr' => [
                'class' => 'department-save-form',
            ],
        ]);
        $resolver->setAllowedValues('mode', ['create', 'edit']);
    }
}
