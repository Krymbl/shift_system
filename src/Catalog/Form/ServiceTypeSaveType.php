<?php

declare(strict_types=1);

namespace App\Catalog\Form;

use App\Catalog\Dto\ServiceTypeSaveDto;
use App\Common\Form\KopeckType;
use App\Organization\Entity\Position;
use App\Organization\Repository\PositionRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ServiceTypeSaveType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $currentPosition = ($options['data'] ?? null)?->requiredPosition;

        $builder
            ->add('name', TextType::class, [
                'label' => 'Название',
                'attr' => [
                    'class' => 'name-input',
                    'placeholder' => 'Введите название',
                    'minlength' => 3,
                    'maxlength' => 255,
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Описание',
                'required' => false,
                'attr' => [
                    'class' => 'description-input',
                    'placeholder' => 'Введите описание',
                    'maxlength' => 2000,
                ],
            ])
            ->add('internal', CheckboxType::class, [
                'label' => 'Внутренняя услуга',
                'required' => false,
                'attr' => [
                    'class' => 'internal-checkbox',
                    'data-service-price-target' => 'internal',
                    'data-action' => 'change->service-price#toggle',
                ],
            ])
            ->add('clientPrice', KopeckType::class, [
                'label' => 'Цена для клиента, руб.',
                'required' => false,
                'attr' => [
                    'class' => 'client-price-input',
                    'data-service-price-target' => 'price',
                    'placeholder' => 'Введите цену в рублях',
                ],
            ])
            ->add('employeePay', KopeckType::class, [
                'label' => 'Оплата сотруднику, руб.',
                'attr' => [
                    'class' => 'employee-pay-input',
                    'placeholder' => 'Введите оплату в рублях',
                ],
            ])
            ->add('durationMinutes', IntegerType::class, [
                'label' => 'Длительность, мин',
                'invalid_message' => 'Введите целое число минут',
                'attr' => [
                    'class' => 'duration-input',
                    'placeholder' => 'Введите длительность в минутах',
                    'min' => 1,
                    'max' => 600,
                    'step' => 1,
                ],
            ])
            ->add('requiredPosition', EntityType::class, [
                'attr' => ['class' => 'required-position-input'],
                'label' => 'Рекомендуемая должность',
                'class' => Position::class,
                'query_builder' => static fn (PositionRepository $repository): QueryBuilder =>
                    $repository->createActiveListQueryBuilder($currentPosition),
                'choice_label' => static fn (Position $position): string => $position->isArchived()
                    ? $position->getName() . ' (в архиве — снимите или замените)'
                    : $position->getName(),
                'placeholder' => '- Не выбрана -',
                'required' => false,
            ])
            ->add('removedChecklistItemIds', CollectionType::class, [
                'entry_type' => HiddenType::class,
                'entry_options' => [
                    'trim' => false,
                    'attr' => [
                        'class' => 'removed-checklist-item-id-input'
                    ]
                ],
                'allow_add' => true,
                'allow_delete' => true,
                'label' => false,
                'row_attr' => ['hidden' => true],
                'attr' => [
                    'data-removed-checklist-items' => ''
                ],
            ])
            ->add('checklistItems', CollectionType::class, [
                'label' => 'Чек-лист',
                'entry_type' => ServiceChecklistItemSaveType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'entry_options' => [
                    'label' => false,
                    'row_attr' => [
                        'data-checklist-row' => ''
                    ],
                ],
                'attr' => [
                    'class' => 'checklist-items-input',
                    'data-controller' => 'checklist'
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ServiceTypeSaveDto::class,
            'invalid_message' => 'Некорректные данные услуги. Обновите страницу и повторите ввод.',
            'attr' => [
                'class' => 'service-type-save-form',
                'data-controller' => 'service-price',
            ],
        ]);
    }
}
