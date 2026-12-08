<?php

declare(strict_types=1);

namespace App\Catalog\Form;

use App\Catalog\Dto\ServiceTypeSaveDto;
use App\Organization\Entity\Position;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ServiceTypeSaveType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Название',
                'attr' => [
                    'class' => 'name-input',
                    'placeholder' => 'Введите название',
                    'minlength' => 3,
                    'maxlength' => 255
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
                ],
            ])
            ->add('clientPrice', MoneyType::class, [
                'currency' => 'RUB',
                'divisor' => 100,
                'input' => 'integer',
                'scale' => 2,
                'html5' => true,
                'label' => 'Цена для клиента, рубли',
                'invalid_message' => 'Введите число',
                'required' => false,
                'attr' => [
                    'class' => 'price-input',
                    'placeholder' => 'Введите цену в рублях',
                    'min' => 0.01,
                    'step' => 0.01,
                ],
            ])
            ->add('employeePay', MoneyType::class, [
                'currency' => 'RUB',
                'divisor' => 100,
                'input' => 'integer',
                'scale' => 2,
                'html5' => true,
                'label' => 'Оплата сотруднику, рубли',
                'invalid_message' => 'Введите число',
                'attr' => [
                    'class' => 'pay-input',
                    'placeholder' => 'Введите оплату в рублях',
                    'min' => 0,
                    'step' => 0.01,
                ],
            ])
            ->add('durationMinutes', IntegerType::class, [
                'label' => 'Длительность, мин',
                'attr' => [
                    'class' => 'duration-input',
                    'placeholder' => 'Введите длительность в минутах',
                    'min' => 1,
                    'step' => 1,
                ],
            ])
            ->add('requiredPosition', EntityType::class, [
                'label' => 'Рекомендуемая должность',
                'class' => Position::class,
                'choice_label' => 'name',
                'placeholder' => '- Не выбрана -',
                'required' => false,
            ])
            ->add('checklistItems', CollectionType::class, [
                'entry_type' => ServiceChecklistItemSaveType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'entry_options' => [
                    'position_readonly' => true,
                    'row_attr' => ['data-checklist-row' => ''],
                ],
                'attr' => ['data-controller' => 'checklist'],
            ]);

        $builder->addEventListener(
            FormEvents::PRE_SUBMIT,
            function (FormEvent $event): void {
                $inputs = $event->getData();

                if (!is_array($inputs)) {
                    return;
                }

                if (isset($inputs['internal'])) {
                    $inputs['clientPrice'] = null;
                }

                if (is_array($inputs['checklistItems'] ?? null)) {
                    $position = 1;
                    foreach ($inputs['checklistItems'] as $key => $item) {
                        if (is_array($item)) {
                            $inputs['checklistItems'][$key]['position'] = (string)$position;
                            ++$position;
                        }
                    }
                }

                $event->setData($inputs);
            }
        );
        //todo обработчик на дианмичсекое появление инупта в зависимости от чекбокса?
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ServiceTypeSaveDto::class,
            'attr' => [
                'class' => 'service-type-save-form'
            ],
        ]);
    }
}
