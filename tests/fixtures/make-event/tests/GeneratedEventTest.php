<?php

namespace App\Tests;

use App\Entity\Order;
use App\Event\OrderPlacedEvent;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class GeneratedEventTest extends KernelTestCase
{
    public function testListenersReceiveTheEvent()
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');

        $received = null;
        $dispatcher->addListener(OrderPlacedEvent::class, static function (OrderPlacedEvent $event) use (&$received): void {
            $received = $event;
        });

        $order = new Order();
        $placedAt = new \DateTimeImmutable();
        $event = new OrderPlacedEvent($order, null, true, $placedAt);

        // dispatched under its class name
        self::assertSame($event, $dispatcher->dispatch($event));
        self::assertSame($event, $received);
        self::assertSame($order, $event->getOrder());
        self::assertNull($event->getCoupon());
        self::assertTrue($event->isPaid());
        self::assertSame($placedAt, $event->getPlacedAt());
    }
}
