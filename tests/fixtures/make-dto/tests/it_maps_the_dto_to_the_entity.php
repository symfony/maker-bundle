<?php

namespace App\Tests;

use App\Controller\Input\ProductInput;
use App\Entity\Product;
use App\Enum\ProductStatus;
use PHPUnit\Framework\TestCase;
use Symfony\Component\ObjectMapper\ObjectMapper;
use Symfony\Component\PropertyAccess\PropertyAccess;

class GeneratedDtoTest extends TestCase
{
    public function testTheDtoCreatesTheEntity()
    {
        $input = new ProductInput();
        $input->name = 'Wireless Mouse';
        $input->description = 'A mouse without a cable.';
        $input->price = 2500;
        $input->available = true;
        $input->releasedAt = new \DateTimeImmutable('2026-01-01');
        $input->status = ProductStatus::Published;

        $product = self::createObjectMapper()->map($input);

        $this->assertInstanceOf(Product::class, $product);
        $this->assertNull($product->getId());
        $this->assertSame('Wireless Mouse', $product->getName());
        $this->assertSame('A mouse without a cable.', $product->getDescription());
        $this->assertSame(2500, $product->getPrice());
        $this->assertTrue($product->isAvailable());
        $this->assertEquals(new \DateTimeImmutable('2026-01-01'), $product->getReleasedAt());
        $this->assertSame(ProductStatus::Published, $product->getStatus());
    }

    public function testTheDtoUpdatesAnExistingEntity()
    {
        $product = (new Product())->setName('Wireless Mouse')->setPrice(2500);

        $input = new ProductInput();
        $input->name = 'Wireless Keyboard';
        $input->price = 4500;
        $input->available = false;
        $input->releasedAt = new \DateTimeImmutable('2026-02-01');
        $input->status = ProductStatus::Draft;

        $mapped = self::createObjectMapper()->map($input, $product);

        $this->assertSame($product, $mapped);
        $this->assertSame('Wireless Keyboard', $product->getName());
        $this->assertSame(4500, $product->getPrice());
        $this->assertSame(ProductStatus::Draft, $product->getStatus());
    }

    private static function createObjectMapper(): ObjectMapper
    {
        return new ObjectMapper(propertyAccessor: PropertyAccess::createPropertyAccessor());
    }
}
