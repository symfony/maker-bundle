<?php

namespace App\Tests;

use App\Controller\Input\ProductInput;
use App\Enum\ProductStatus;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class GeneratedDtoTest extends KernelTestCase
{
    public function testTheDtoRequiresTheFieldsThatAreNotNullable()
    {
        $violations = self::getContainer()->get('validator')->validate(new ProductInput());

        $invalidProperties = [];
        foreach ($violations as $violation) {
            $invalidProperties[] = $violation->getPropertyPath();
        }

        $this->assertSame(['name', 'price', 'available', 'releasedAt', 'status'], $invalidProperties);
    }

    public function testTheDtoRejectsTooLongStrings()
    {
        $input = $this->createValidInput();
        $input->name = str_repeat('a', 101);

        $violations = self::getContainer()->get('validator')->validate($input);

        $this->assertCount(1, $violations);
        $this->assertSame('name', $violations[0]->getPropertyPath());
    }

    public function testAValidDtoHasNoViolations()
    {
        $violations = self::getContainer()->get('validator')->validate($this->createValidInput());

        $this->assertCount(0, $violations);
    }

    private function createValidInput(): ProductInput
    {
        $input = new ProductInput();
        $input->name = 'Wireless Mouse';
        $input->price = 2500;
        $input->available = true;
        $input->releasedAt = new \DateTimeImmutable('2026-01-01');
        $input->status = ProductStatus::Published;

        return $input;
    }
}
