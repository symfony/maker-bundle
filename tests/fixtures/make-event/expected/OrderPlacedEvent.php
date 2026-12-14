<?php

namespace App\Event;

use App\Entity\Order;
use Symfony\Contracts\EventDispatcher\Event;

final class OrderPlacedEvent extends Event
{
    public function __construct(
        public readonly Order $order,
        public readonly ?string $coupon,
        public readonly bool $paid,
        public readonly ?\DateTimeImmutable $placedAt,
    ) {
    }
}
