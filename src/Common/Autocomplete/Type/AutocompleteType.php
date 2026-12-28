<?php

declare(strict_types=1);

namespace App\Common\Autocomplete\Type;

use App\Common\Autocomplete\Loader\AutocompleteChoiceLoader;
use Closure;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\UX\Autocomplete\Form\AutocompleteChoiceType;

final class AutocompleteType extends AbstractType
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setRequired(['autocomplete_route', 'label_loader'])
            ->setAllowedTypes('autocomplete_route', 'string')
            ->setAllowedTypes('label_loader', Closure::class)
            ->setAllowedValues('multiple', [false])
            ->setDefaults([
                'route_parameters' => [],
                'choice_loader' => static fn (Options $options): AutocompleteChoiceLoader =>
                    new AutocompleteChoiceLoader($options['label_loader']),
                'autocomplete_url' => fn (Options $options): string =>
                    $this->urlGenerator->generate($options['autocomplete_route'], $options['route_parameters']),
                'preload' => 'focus',
                'min_characters' => 1,
                'loading_more_text' => 'Загрузка результатов…',
                'choice_translation_domain' => false,
                'invalid_message' => 'Выберите значение из списка',
                'no_results_found_text' => 'Ничего не найдено',
                'no_more_results_text' => 'Больше результатов нет',
            ]);
    }

    public function getParent(): string
    {
        return AutocompleteChoiceType::class;
    }
}
