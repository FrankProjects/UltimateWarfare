<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Tests\Util;

use FrankProjects\UltimateWarfare\Util\NameValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NameValidatorTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function validNameProvider(): array
    {
        return [
            'lowercase letters' => ['frank'],
            'mixed case and digits' => ['Bruklin2'],
            'underscore and dash' => ['the_great-one'],
            'only underscores and dashes' => ['_-_'],
        ];
    }

    #[DataProvider('validNameProvider')]
    public function testValidName(string $name): void
    {
        self::assertTrue(NameValidator::isValid($name, 3, 20));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidNameProvider(): array
    {
        return [
            'empty' => [''],
            'space' => ['the great'],
            'html' => ['<img src=x onerror=alert(1)>'],
            'double quote' => ['frank"'],
            'single quote' => ["frank'"],
            'ampersand' => ['a&b'],
            'accented letter' => ['Zoë'],
            'cyrillic look-alike' => ["fr\u{0430}nk"],
            'trailing newline' => ["frank\n"],
            'tab' => ["fr\tank"],
            'dot' => ['fr.ank'],
        ];
    }

    #[DataProvider('invalidNameProvider')]
    public function testInvalidName(string $name): void
    {
        self::assertFalse(NameValidator::isValid($name, 1, 20));
    }

    public function testLengthLimitsAreInclusive(): void
    {
        self::assertFalse(NameValidator::isValid('ab', 3, 5));
        self::assertTrue(NameValidator::isValid('abc', 3, 5));
        self::assertTrue(NameValidator::isValid('abcde', 3, 5));
        self::assertFalse(NameValidator::isValid('abcdef', 3, 5));
    }

    public function testAllowedCharactersWorkAsHtmlPatternInVMode(): void
    {
        // Browsers compile pattern attributes with the "v" flag, where an unescaped "-" in a class is an error
        self::assertStringContainsString('\-', NameValidator::ALLOWED_CHARACTERS);
    }

    public function testDescribe(): void
    {
        self::assertSame('3 to 20 characters: letters, digits, "_" and "-"', NameValidator::describe(3, 20));
    }
}
