<?php

declare(strict_types=1);

namespace App\Organization\Form\Autocomplete;

use App\Common\Autocomplete\Type\AutocompleteType;
use App\Organization\Service\Autocomplete\DepartmentAutocompleteService;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class DepartmentAutocompleteType extends AbstractType
{
    public function __construct(
        private readonly DepartmentAutocompleteService $service,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                'location_ids' => [],
                'include_inactive' => false,
                'route_parameters' => static fn (Options $options): array =>
                    ['includeInactive' => (int) $options['include_inactive']],
                'autocomplete_route' => 'api_department_autocomplete',
                'label_loader' => fn (Options $options): \Closure =>
                    fn (int $id): ?string => $this->service->getChoiceLabel(
                        $id,
                        $options['location_ids'],
                        $options['include_inactive'],
                    ),
                'label' => 'Отдел',
                'placeholder' => 'Название отдела или точки',
                'attr' => ['class' => 'department-input'],
            ])
            ->setAllowedTypes('include_inactive', 'bool')
            ->setAllowedTypes('location_ids', ['null', 'int[]']);
    }

    public function getParent(): string
    {
        return AutocompleteType::class;
    }
}
