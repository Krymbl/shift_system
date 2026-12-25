<?php

declare(strict_types=1);

namespace App\Customer\Form\Autocomplete;

use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\Common\Autocomplete\Type\AutocompleteType;
use App\Customer\Service\Autocomplete\ClientAutocompleteService;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ClientAutocompleteType extends AbstractType
{
    public function __construct(
        private readonly ClientAutocompleteService $service,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'min_characters' => AutocompleteQueryDto::NAME_MIN_LENGTH,
            'autocomplete_route' => 'api_client_autocomplete',
            'label_loader' => $this->service->getChoiceLabel(...),
            'label' => 'Клиент',
            'placeholder' => 'Введите ФИО клиента',
            'attr' => ['class' => 'client-input'],
        ]);
    }

    public function getParent(): string
    {
        return AutocompleteType::class;
    }
}
