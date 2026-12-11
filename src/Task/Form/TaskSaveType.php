<?php

declare(strict_types=1);

namespace App\Task\Form;

use App\Catalog\Entity\ServiceType;
use App\Catalog\Repository\ServiceTypeRepository;
use App\Common\Form\Listener\MoneyPrecisionListener;
use App\Organization\Entity\Location;
use App\Organization\Entity\Position;
use App\Task\Dto\TaskSaveDto;
use App\WorkOrder\Entity\WorkOrder;
use App\WorkOrder\Enum\WorkOrderStatus;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Event\PreSubmitEvent;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class TaskSaveType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['is_create']) {
            $builder->add('serviceType', EntityType::class, [
                'label' => 'Услуга',
                'class' => ServiceType::class,
                'choice_label' => 'name',
                'required' => false,
                'placeholder' => 'Разовая задача',
                'attr' => ['data-task-service' => ''],
                'query_builder' => static fn (ServiceTypeRepository $repository): QueryBuilder => $repository
                    ->createQueryBuilder('s')
                    ->leftJoin('s.serviceChecklistItems', 'item')->addSelect('item')
                    ->where('s.archivedAt IS NULL')
                    ->orderBy('s.name', 'ASC')
                    ->addOrderBy('item.position', 'ASC')
                    ->addOrderBy('item.id', 'ASC'),
                //todo слишком затратно, при возможности убрать
                'choice_attr' => static function (ServiceType $service): array {
                    $items = [];
                    foreach ($service->getServiceChecklistItems() as $item) {
                        $items[] = $item->getText();
                    }

                    return ['data-task-defaults' => json_encode([
                        'name' => $service->getName(),
                        'description' => $service->getDescription(),
                        'employeePay' => $service->getEmployeePay(),
                        'clientPrice' => $service->getClientPrice(),
                        'requiredPosition' => $service->getRequiredPosition()?->getId(),
                        'items' => $items,
                    ], JSON_THROW_ON_ERROR)];
                },
            ]);
        }

        $builder
            ->add('name', TextType::class, [
                'label' => 'Название'
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Описание',
                'required' => false
            ])
            ->add('location', EntityType::class, [
                'label' => 'Точка', 'class' => Location::class, 'choice_label' => 'name',
                'query_builder' => $options['is_create'] ? static fn (EntityRepository $repository): QueryBuilder =>
                    $repository->createQueryBuilder('l')->where('l.closedAt IS NULL')->orderBy('l.name', 'ASC') : null,
                'attr' => ['data-task-location' => ''],
                'disabled' => !$options['is_create'],
            ])
            ->add('workOrder', EntityType::class, [
                'label' => 'Заказ-наряд', 'class' => WorkOrder::class, 'choice_label' => 'id',
                'query_builder' => $options['is_create'] ? static fn (EntityRepository $repository): QueryBuilder =>
                    $repository->createQueryBuilder('w')->where('w.status = :status')
                        ->setParameter('status', WorkOrderStatus::OPEN)->orderBy('w.id', 'DESC') : null,
                'choice_attr' => static fn (WorkOrder $order): array => ['data-location-id' => $order->getLocation()->getId()],
                'attr' => $options['is_create'] ? ['data-controller' => 'task-work-order'] : [],
                'required' => false,
                'disabled' => !$options['is_create'],
            ])
            ->add('requiredPosition', EntityType::class, [
                'label' => 'Рекомендуемая должность', 'class' => Position::class, 'choice_label' => 'name',
                'query_builder' => $options['editable_instructions'] ? static fn (EntityRepository $repository): QueryBuilder =>
                    $repository->createQueryBuilder('p')->where('p.archivedAt IS NULL')->orderBy('p.name', 'ASC') : null,
                'disabled' => !$options['editable_instructions'],
                'required' => false,
            ])
            ->add('deadlineAt', DateTimeType::class, [
                'label' => 'Дедлайн', 'widget' => 'single_text', 'input' => 'datetime_immutable',
                'required' => false,
            ]);

        foreach (['employeePay' => 'Оплата сотруднику, руб.', 'clientPrice' => 'Цена для клиента, руб.'] as $field => $label) {
            $builder->add($field, MoneyType::class, [
                'label' => $label,
                'currency' => 'RUB',
                'divisor' => 100,
                'input' => 'integer',
                'scale' => 2,
                'html5' => true,
                'attr' => ['min' => 0, 'step' => 0.01],
                'required' => $field === 'employeePay',
                'disabled' => !$options['is_create'],
                'invalid_message' => 'Введите сумму с точностью до копеек',
            ]);
            $builder->get($field)->addEventListener(FormEvents::PRE_SUBMIT, new MoneyPrecisionListener());
        }

        $builder->add('checklistItems', CollectionType::class, [
            'entry_type' => TaskChecklistItemSaveType::class,
            'entry_options' => ['row_attr' => ['data-checklist-row' => '']],
            'allow_add' => $options['editable_instructions'],
            'allow_delete' => $options['editable_instructions'],
            'disabled' => !$options['editable_instructions'],
            'attr' => $options['editable_instructions'] ? ['data-controller' => 'checklist'] : [],
        ]);

        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (PreSubmitEvent $event): void {
            $data = $event->getData();
            if (!is_array($data['checklistItems'] ?? null)) {
                return;
            }

            $position = 1;
            foreach ($data['checklistItems'] as $key => $row) {
                if (is_array($row)) {
                    $data['checklistItems'][$key]['position'] = (string) $position++;
                }
            }

            $event->setData($data);
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TaskSaveDto::class,
            'is_create' => true,
            'editable_instructions' => true,
            'attr' => ['class' => 'task-save-form'],
        ]);
        $resolver->setAllowedTypes('is_create', 'bool');
        $resolver->setAllowedTypes('editable_instructions', 'bool');
    }
}
