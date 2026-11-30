<?php

namespace App\Tests;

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
}
