<?php

declare(strict_types=1);

namespace App\WorkOrder\Form\Autocomplete;

use App\Common\Autocomplete\Type\AutocompleteType;
use App\WorkOrder\Service\Autocomplete\WorkObjectAutocompleteService;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class WorkObjectAutocompleteType extends AbstractType
{
    public function __construct(
        private readonly WorkObjectAutocompleteService $service,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'autocomplete_route' => 'api_work-object_autocomplete',
            'label_loader' => $this->service->getChoiceLabel(...),
            'label' => 'Объект',
            'placeholder' => 'Идентификатор или ФИО владельца',
            'attr' => ['class' => 'work-object-input'],
        ]);
    }

    public function getParent(): string
    {
        return AutocompleteType::class;
    }
}
