<?php

namespace App\Tests;

use App\Model\FooBarSubject;
use App\Validator\FooBar;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class GeneratedValidatorTest extends KernelTestCase
{
    public function testGeneratedConstraint()
    {
        $deprecations = [];
        set_error_handler(static function (int $type, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, \E_USER_DEPRECATED | \E_DEPRECATED);

        try {
            $constraint = new FooBar(mode: 'loose', groups: ['Default']);
            $violations = self::getContainer()->get('validator')->validate('abc', $constraint);
        } finally {
            restore_error_handler();
        }

        self::assertSame([], $deprecations);
        self::assertSame('loose', $constraint->mode);
        self::assertCount(1, $violations);
        self::assertSame('The string "abc" contains an illegal character: it can only contain letters or numbers.', $violations[0]->getMessage());
    }

    public function testGeneratedConstraintConfiguredInYaml()
    {
        $deprecations = [];
        set_error_handler(static function (int $type, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, \E_USER_DEPRECATED | \E_DEPRECATED);

        try {
            // config/validator/validation.yaml passes the "mode" option to the constraint
            $violations = self::getContainer()->get('validator')->validate(new FooBarSubject());
        } finally {
            restore_error_handler();
        }

        self::assertSame([], $deprecations);
        self::assertCount(1, $violations);
        self::assertInstanceOf(FooBar::class, $constraint = $violations[0]->getConstraint());
        self::assertSame('loose', $constraint->mode);
    }
}
