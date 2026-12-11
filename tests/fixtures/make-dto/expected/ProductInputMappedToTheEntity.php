<?php

namespace App\Controller\Input;

use App\Entity\Product;
use App\Enum\ProductStatus;
use Symfony\Component\ObjectMapper\Attribute\Map;
use Symfony\Component\Validator\Constraints as Assert;

#[Map(target: Product::class)]
final class ProductInput
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    public ?string $name = null;

    public ?string $description = null;

    #[Assert\NotNull]
    public ?int $price = null;

    #[Assert\NotNull]
    public ?bool $available = null;

    #[Assert\NotNull]
    public ?\DateTimeImmutable $releasedAt = null;

    #[Assert\NotNull]
    public ?ProductStatus $status = null;
}
