<?php

/*
 * This file is part of the Symfony MakerBundle package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Bundle\MakerBundle\Tests\Maker;

use Symfony\Bundle\MakerBundle\Maker\MakeEvent;
use Symfony\Bundle\MakerBundle\Test\MakerTestCase;
use Symfony\Bundle\MakerBundle\Test\MakerTestRunner;

class MakeEventTest extends MakerTestCase
{
    private const EXPECTED_PATH = __DIR__.'/../fixtures/make-event/expected/';

    protected function getMakerClass(): string
    {
        return MakeEvent::class;
    }

    public static function getTestDetails(): \Generator
    {
        yield 'it_makes_an_event' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->runMaker([
                    // event class name
                    'OrderShipped',
                    // no property
                    '',
                ]);

                self::assertFileEquals(self::EXPECTED_PATH.'OrderShippedEvent.php', $runner->getPath('src/Event/OrderShippedEvent.php'));
            }),
        ];

        yield 'it_makes_an_event_non_interactively' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $output = $runner->runMaker([], 'OrderShipped --no-interaction');

                self::assertStringContainsString('Success', $output);
                self::assertFileEquals(self::EXPECTED_PATH.'OrderShippedEvent.php', $runner->getPath('src/Event/OrderShippedEvent.php'));
            }),
        ];

        yield 'it_makes_an_event_with_properties' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                self::writeClass($runner, 'Entity', 'Order');

                $output = $runner->runMaker([
                    // event class name
                    'OrderPlaced',
                    // not a valid property name, so it is asked again
                    '1st',
                    // property name, type, nullable
                    'order', 'Order', 'n',
                    // taken, so the name is asked again
                    'order',
                    // property name, unknown type asked again, type, nullable
                    'coupon', 'Coupon', 'string', 'y',
                    // property name, type, nullable
                    'paid', 'bool', 'n',
                    // property name, type: the "?" of PHP makes it nullable without asking
                    'placedAt', '?DateTimeImmutable',
                    // no more properties
                    '',
                ]);

                self::assertFileEquals(self::EXPECTED_PATH.'OrderPlacedEvent.php', $runner->getPath('src/Event/OrderPlacedEvent.php'));
                self::assertStringContainsString('$dispatcher->dispatch(new OrderPlacedEvent($order, $coupon, $paid, $placedAt))', $output);
                self::assertStringContainsString('php bin/console make:listener OrderPlacedListener "App\Event\OrderPlacedEvent"', $output);

                self::runEventTest($runner);
            }),
        ];

        yield 'it_makes_an_event_with_properties_non_interactively' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                self::writeClass($runner, 'Entity', 'Order');

                // "?" works both after the definition and before the type
                $output = $runner->runMaker([], 'OrderPlaced --property=order:Order --property=coupon? --property=paid:bool --property=placedAt:?DateTimeImmutable --no-interaction');

                self::assertStringContainsString('Success', $output);
                self::assertFileEquals(self::EXPECTED_PATH.'OrderPlacedEvent.php', $runner->getPath('src/Event/OrderPlacedEvent.php'));

                self::runEventTest($runner);
            }),
        ];

        yield 'it_makes_an_event_with_a_property_named_like_its_parent_class' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                self::writeClass($runner, 'Entity', 'Event');

                $runner->runMaker([], 'TicketBooked --property="event:App\Entity\Event" --no-interaction');

                $eventContents = file_get_contents($runner->getPath('src/Event/TicketBookedEvent.php'));

                self::assertStringContainsString('use App\Entity\Event as EntityEvent;', $eventContents);
                self::assertStringContainsString('use Symfony\Contracts\EventDispatcher\Event;', $eventContents);
                self::assertStringContainsString('final class TicketBookedEvent extends Event', $eventContents);
                self::assertStringContainsString('private EntityEvent $event,', $eventContents);
                self::assertStringContainsString('public function getEvent(): EntityEvent', $eventContents);
            }),
        ];

        yield 'it_rejects_invalid_input_non_interactively' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                self::writeClass($runner, 'Entity', 'Order');
                self::writeClass($runner, 'Model', 'Order');

                $invalidArguments = [
                    '' => 'The "name" argument is required',
                    '123' => '"App\Event\123Event" is not valid as a PHP class name',
                    'OrderPlaced --property=:string' => 'The definition ":string" is missing a property name',
                    'OrderPlaced --property=1st' => '"1st" is not a valid PHP property name',
                    // the constructor would have a $this parameter
                    'OrderPlaced --property=this' => '"this" is not a valid PHP property name',
                    'OrderPlaced --property=order --property=order:int' => 'The "order" property already exists',
                    'OrderPlaced --property=order:Ordr' => 'Invalid type "Ordr"',
                    'OrderPlaced --property=order:Order' => 'The class "Order" is ambiguous',
                ];

                foreach ($invalidArguments as $arguments => $expectedError) {
                    $output = $runner->runMaker([], \sprintf('%s --no-interaction', $arguments), allowedToFail: true);

                    self::assertStringContainsString($expectedError, $output, \sprintf('"%s" was not rejected.', $arguments));
                    // nothing is written before every definition has been parsed
                    self::assertSame([], glob($runner->getPath('src/Event/*.php')));
                }
            }),
        ];
    }

    private static function writeClass(MakerTestRunner $runner, string $namespace, string $class): void
    {
        $runner->writeFile(\sprintf('src/%s/%s.php', $namespace, $class), <<<PHP
            <?php

            namespace App\\{$namespace};

            class {$class}
            {
            }
            PHP);
    }

    private static function runEventTest(MakerTestRunner $runner): void
    {
        $runner->copy(
            'make-event/tests/GeneratedEventTest.php',
            'tests/GeneratedEventTest.php'
        );

        $runner->runTests();
    }
}
