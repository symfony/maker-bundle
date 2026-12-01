<?php

namespace App\Event;

use App\Entity\Order;
use Symfony\Contracts\EventDispatcher\Event;

final class OrderPlacedEvent extends Event
{
    public function __construct(
        private Order $order,
        private ?string $coupon,
        private bool $paid,
        private ?\DateTimeImmutable $placedAt,
    ) {
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    public function getCoupon(): ?string
    {
        return $this->coupon;
    }

    public function isPaid(): bool
    {
        return $this->paid;
    }

    public function getPlacedAt(): ?\DateTimeImmutable
    {
        return $this->placedAt;
    }
}
