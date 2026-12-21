<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Twig;

use FrankProjects\UltimateWarfare\Util\NameValidator;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Name inputs show and check the same rule as the server (NameValidator)
 */
class NameValidatorExtension extends AbstractExtension
{
    #[\Override]
    public function getFunctions(): array
    {
        return [
            // For the pattern attribute of a name input
            new TwigFunction('name_pattern', static fn(): string => NameValidator::ALLOWED_CHARACTERS . '+'),
            new TwigFunction('name_rule', NameValidator::describe(...)),
        ];
    }
}
