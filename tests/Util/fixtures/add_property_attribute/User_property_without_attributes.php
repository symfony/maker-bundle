<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\Mapping\Column;

#[ORM\Entity]
class User
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column()]
    private ?int $id = null;

    #[ORM\ManyToOne]
    private ?Team $team = null;

    #[Column(length: 255)]
    private ?string $nickname = null;

    public function __construct(
        #[ORM\Column]
        private string $firstName,
        private string $lastName = '',
    ) {
    }
}
