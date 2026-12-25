<?php

declare(strict_types=1);

namespace App\Task\Form\Autocomplete;

use App\Common\Autocomplete\Type\AutocompleteType;
use App\Task\Service\Autocomplete\TaskAutocompleteService;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class TaskAutocompleteType extends AbstractType
{
    public function __construct(
        private readonly TaskAutocompleteService $service,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                'location_ids' => [],
                'autocomplete_route' => 'api_task_autocomplete',
                'label_loader' => fn (Options $options): \Closure =>
                    fn (int $id): ?string => $this->service->getChoiceLabel($id, $options['location_ids']),
                'label' => 'Задача',
                'placeholder' => 'Номер или название задачи',
                'attr' => ['class' => 'task-input'],
            ])
            ->setAllowedTypes('location_ids', ['null', 'int[]']);
    }

    public function getParent(): string
    {
        return AutocompleteType::class;
    }
}
