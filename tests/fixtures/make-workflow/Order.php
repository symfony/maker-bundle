<?php

namespace App\Model;

class Order
{
    private ?string $reference = null;

    public function getReference(): ?string
    {
        return $this->reference;
    }
}
