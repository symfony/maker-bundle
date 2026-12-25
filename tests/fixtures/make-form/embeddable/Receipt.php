<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
class Receipt
{
    #[ORM\Column(length: 255)]
    private ?string $ingredients = null;

    #[ORM\Column(length: 255)]
    private ?string $steps = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $cookedAt = null;
}
