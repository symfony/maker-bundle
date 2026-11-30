<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\Mapping\JoinColumn;

#[ORM\Entity]
class User
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column()]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[JoinColumn(nullable: false)]
    private ?Team $team = null;

    private ?string $nickname = null;

    public function __construct(
        #[ORM\Column]
        private string $firstName,
        private string $lastName = '',
    ) {
    }
}
