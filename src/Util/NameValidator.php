<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Util;

/**
 * The one rule for names other players see (player and federation names); change it only here
 */
final class NameValidator
{
    /**
     * The characters a name may contain: letters a-z and A-Z, digits, "_" and "-".
     * Also the HTML pattern attribute of name inputs (followed by "+"), so it must work in PHP and in
     * JavaScript regular expressions in "v" mode, which requires "-" to be escaped
     */
    public const string ALLOWED_CHARACTERS = '[a-zA-Z0-9_\-]';

    public static function isValid(string $name, int $minLength, int $maxLength): bool
    {
        $length = strlen($name);
        if ($length < $minLength || $length > $maxLength) {
            return false;
        }

        return preg_match('/^' . self::ALLOWED_CHARACTERS . '+\z/', $name) === 1;
    }

    /**
     * For error messages and form help, e.g. '3 to 20 characters: letters, digits, "_" and "-"'
     */
    public static function describe(int $minLength, int $maxLength): string
    {
        return "{$minLength} to {$maxLength} characters: letters, digits, \"_\" and \"-\"";
    }
}
