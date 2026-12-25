<?php

declare(strict_types=1);

namespace App\Organization\Form\Autocomplete;

use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\Common\Autocomplete\Type\AutocompleteType;
use App\Identity\Entity\User;
use App\Organization\Enum\Autocomplete\EmployeeSearchScope;
use App\Organization\Service\Autocomplete\EmployeeAutocompleteService;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class EmployeeAutocompleteType extends AbstractType
{
    public function __construct(
        private readonly EmployeeAutocompleteService $service,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults([
                'actor' => null,
                'location_ids' => [],
                'scope' => EmployeeSearchScope::ACTIVE,
                'route_parameters' => static fn (Options $options): array =>
                    ['scope' => $options['scope']->value],
                'min_characters' => AutocompleteQueryDto::NAME_MIN_LENGTH,
                'autocomplete_route' => 'api_employee_autocomplete',
                'label_loader' => fn (Options $options): \Closure =>
                    fn (int $id): ?string => $this->service->getChoiceLabel(
                        $id,
                        $options['location_ids'],
                        $options['scope'],
                        $options['actor'],
                    ),
                'label' => 'Сотрудник',
                'placeholder' => 'Введите ФИО сотрудника',
                'attr' => ['class' => 'employee-input'],
            ])
            ->setAllowedTypes('actor', ['null', User::class])
            ->setAllowedTypes('scope', EmployeeSearchScope::class)
            ->setAllowedTypes('location_ids', ['null', 'int[]']);
    }

    public function getParent(): string
    {
        return AutocompleteType::class;
    }
}
