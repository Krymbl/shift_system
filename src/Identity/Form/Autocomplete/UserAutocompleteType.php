<?php

declare(strict_types=1);

namespace App\Identity\Form\Autocomplete;

use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use App\Common\Autocomplete\Type\AutocompleteType;
use App\Identity\Service\Autocomplete\UserAutocompleteService;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class UserAutocompleteType extends AbstractType
{
    public function __construct(
        private readonly UserAutocompleteService $service,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'min_characters' => AutocompleteQueryDto::NAME_MIN_LENGTH,
            'autocomplete_route' => 'api_user_autocomplete',
            'label_loader' => $this->service->getChoiceLabel(...),
            'label' => 'Пользователь',
            'placeholder' => 'Введите фамилию, имя или отчество',
            'invalid_message' => 'Выберите пользователя из списка',
            'no_results_found_text' => 'Пользователи не найдены',
            'no_more_results_text' => 'Больше пользователей нет',
            'attr' => ['class' => 'user-input'],
        ]);
    }

    public function getParent(): string
    {
        return AutocompleteType::class;
    }
}
