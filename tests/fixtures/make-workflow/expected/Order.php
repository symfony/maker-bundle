<?php

namespace App\Model;

class Order
{
    private ?string $reference = null;

    private ?string $marking = null;

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function getMarking(): ?string
    {
        return $this->marking;
    }

    public function setMarking(?string $marking): static
    {
        $this->marking = $marking;

        return $this;
    }
}
