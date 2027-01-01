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

use Symfony\Bundle\MakerBundle\Maker\MakeDoctrineListener;
use Symfony\Bundle\MakerBundle\Test\MakerTestCase;
use Symfony\Bundle\MakerBundle\Test\MakerTestDetails;
use Symfony\Bundle\MakerBundle\Test\MakerTestRunner;
use Symfony\Component\Yaml\Yaml;

class MakeDoctrineListenerTest extends MakerTestCase
{
    private const EXPECTED_LISTENER_PATH = __DIR__.'/../fixtures/make-doctrine-listener/tests/EventListener/';

    private function createMakeDoctrineListenerTest(): MakerTestDetails
    {
        return $this->createMakeDoctrineListenerTestWithoutEntities()
            ->preRun(static function (MakerTestRunner $runner) {
                $runner->copy('make-doctrine-listener/entities/attributes/User.php', 'src/Entity/User.php');
            })
        ;
    }

    private function createMakeDoctrineListenerTestWithoutEntities(): MakerTestDetails
    {
        return $this->buildMakerTest()
            ->addExtraDependencies('doctrine/orm')
        ;
    }

    public function getTestDetails(): \Generator
    {
        yield 'it_make_event_listener_without_conventional_name' => [$this->createMakeDoctrineListenerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->runMaker(
                    [
                        'foo',
                        // event name
                        'preUpdate',
                        // associate with entity?
                        'n',
                    ],
                );

                self::assertFileEquals(
                    self::EXPECTED_LISTENER_PATH.'FooListener.php',
                    $runner->getPath('src/EventListener/FooListener.php'),
                );
            }),
        ];

        yield 'it_make_entity_listener_without_conventional_name' => [$this->createMakeDoctrineListenerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->runMaker(
                    [
                        'fooEntity',
                        // event name
                        'preUpdate',
                        // associate with entity?
                        'y',
                        // entity name
                        'User',
                    ],
                );

                self::assertFileEquals(
                    self::EXPECTED_LISTENER_PATH.'FooEntityListener.php',
                    $runner->getPath('src/EventListener/FooEntityListener.php'),
                );
            }),
        ];

        yield 'it_makes_event_listener_for_known_event' => [$this->createMakeDoctrineListenerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->runMaker(
                    [
                        // listener name
                        'FooListener',
                        // event name
                        'preUpdate',
                        // associate with entity?
                        'n',
                    ],
                );

                self::assertFileEquals(
                    self::EXPECTED_LISTENER_PATH.'FooListener.php',
                    $runner->getPath('src/EventListener/FooListener.php'),
                );
            }),
        ];

        yield 'it_makes_entity_listener_for_known_event' => [$this->createMakeDoctrineListenerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->runMaker(
                    [
                        // listener name
                        'FooEntityListener',
                        // event name
                        'preUpdate',
                        // associate with entity?
                        'y',
                        // entity name
                        'User',
                    ],
                );

                self::assertFileEquals(
                    self::EXPECTED_LISTENER_PATH.'FooEntityListener.php',
                    $runner->getPath('src/EventListener/FooEntityListener.php'),
                );
            }),
        ];

        yield 'it_does_not_offer_entity_listener_without_entities' => [$this->createMakeDoctrineListenerTestWithoutEntities()
            ->run(static function (MakerTestRunner $runner) {
                $runner->runMaker(
                    [
                        // listener name
                        'FooListener',
                        // event name, no entity exists to associate it with
                        'preUpdate',
                    ],
                );

                self::assertFileEquals(
                    self::EXPECTED_LISTENER_PATH.'FooListener.php',
                    $runner->getPath('src/EventListener/FooListener.php'),
                );
            }),
        ];

        yield 'it_does_not_make_entity_listener_for_non_lifecycle_event' => [$this->createMakeDoctrineListenerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->runMaker(
                    [
                        // listener name
                        'BarListener',
                        // event name
                        'postFlush',
                        // associate with entity?
                        'y',
                        // entity name
                        'User',
                    ],
                );

                self::assertFileEquals(
                    self::EXPECTED_LISTENER_PATH.'BarListener.php',
                    $runner->getPath('src/EventListener/BarListener.php'),
                );
            }),
        ];

        yield 'it_makes_event_listener_for_custom_event' => [$this->createMakeDoctrineListenerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->runMaker(
                    [
                        // listener name
                        'BazListener',
                        // event name
                        'onFoo',
                        // associate with entity?
                        'n',
                    ],
                );

                self::assertFileEquals(
                    self::EXPECTED_LISTENER_PATH.'BazListener.php',
                    $runner->getPath('src/EventListener/BazListener.php'),
                );
            }),
        ];

        yield 'it_does_not_make_entity_listener_for_custom_event' => [$this->createMakeDoctrineListenerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->runMaker(
                    [
                        // listener name
                        'BazListener',
                        // event name
                        'onFoo',
                        // associate with entity?
                        'y',
                        // entity name
                        'User',
                    ],
                );

                self::assertFileEquals(
                    self::EXPECTED_LISTENER_PATH.'BazListener.php',
                    $runner->getPath('src/EventListener/BazListener.php'),
                );
            }),
        ];

        yield 'it_makes_event_listener_non_interactively' => [$this->createMakeDoctrineListenerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->runMaker([], 'FooListener preUpdate --no-interaction');

                self::assertFileEquals(
                    self::EXPECTED_LISTENER_PATH.'FooListener.php',
                    $runner->getPath('src/EventListener/FooListener.php'),
                );
            }),
        ];

        yield 'it_makes_entity_listener_non_interactively' => [$this->createMakeDoctrineListenerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->runMaker([], 'FooEntityListener preUpdate User --no-interaction');

                self::assertFileEquals(
                    self::EXPECTED_LISTENER_PATH.'FooEntityListener.php',
                    $runner->getPath('src/EventListener/FooEntityListener.php'),
                );
            }),
        ];

        yield 'it_makes_event_listener_for_custom_event_non_interactively' => [$this->createMakeDoctrineListenerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->runMaker([], 'BazListener onFoo --no-interaction');

                self::assertFileEquals(
                    self::EXPECTED_LISTENER_PATH.'BazListener.php',
                    $runner->getPath('src/EventListener/BazListener.php'),
                );
            }),
        ];

        yield 'it_rejects_entity_for_non_lifecycle_event_non_interactively' => [$this->createMakeDoctrineListenerTest()
            ->run(static function (MakerTestRunner $runner) {
                $output = $runner->runMaker([], 'BarListener postFlush User --no-interaction', allowedToFail: true);

                // the message is wrapped by the console, so only its first line is checked
                self::assertStringContainsString('The "postFlush" event is not a lifecycle event', $output);
                self::assertFileDoesNotExist($runner->getPath('src/EventListener/BarListener.php'));
            }),
        ];

        yield 'it_makes_entity_listener_for_entity_in_sub_namespace_non_interactively' => [$this->createMakeDoctrineListenerTestWithoutEntities()
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy('make-doctrine-listener/entities/attributes/User.php', 'src/Entity/Admin/User.php');
                $runner->replaceInFile('src/Entity/Admin/User.php', 'namespace App\Entity;', 'namespace App\Entity\Admin;');

                $runner->runMaker([], 'FooEntityListener preUpdate "Admin\User" --no-interaction');

                $contents = file_get_contents($runner->getPath('src/EventListener/FooEntityListener.php'));

                // the entity is imported and referred to by its short name
                self::assertStringContainsString("\nuse App\\Entity\\Admin\\User;\n", $contents);
                self::assertStringContainsString('#[AsEntityListener(event: Events::preUpdate, entity: User::class)]', $contents);
                self::assertStringContainsString('public function __invoke(User $entity, PreUpdateEventArgs $event): void', $contents);
            }),
        ];

        yield 'it_rejects_unknown_entity_non_interactively' => [$this->createMakeDoctrineListenerTest()
            ->run(static function (MakerTestRunner $runner) {
                $output = $runner->runMaker([], 'FooEntityListener preUpdate Product --no-interaction', allowedToFail: true);

                self::assertStringContainsString('Entity "Product" doesn\'t exist', $output);
                self::assertFileDoesNotExist($runner->getPath('src/EventListener/FooEntityListener.php'));
            }),
        ];

        yield 'it_rejects_invalid_event_name_non_interactively' => [$this->createMakeDoctrineListenerTest()
            ->run(static function (MakerTestRunner $runner) {
                $output = $runner->runMaker([], 'FooListener on-foo --no-interaction', allowedToFail: true);

                self::assertStringContainsString('"on-foo" is not a valid event name', $output);
                self::assertFileDoesNotExist($runner->getPath('src/EventListener/FooListener.php'));
            }),
        ];

        yield 'it_makes_non_final_listener_classes' => [$this->createMakeDoctrineListenerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->writeFile(
                    'config/packages/dev/maker.yaml',
                    Yaml::dump(['when@dev' => ['maker' => ['generate_final_classes' => false]]])
                );

                $runner->runMaker([], 'FooListener preUpdate --no-interaction');
                $runner->runMaker([], 'FooEntityListener preUpdate User --no-interaction');

                $eventListenerContents = file_get_contents($runner->getPath('src/EventListener/FooListener.php'));
                $entityListenerContents = file_get_contents($runner->getPath('src/EventListener/FooEntityListener.php'));

                self::assertStringContainsString("\nclass FooListener\n", $eventListenerContents);
                self::assertStringNotContainsString('final', $eventListenerContents);
                self::assertStringContainsString("\nclass FooEntityListener\n", $entityListenerContents);
                self::assertStringNotContainsString('final', $entityListenerContents);
            }),
        ];

        yield 'it_requires_event_non_interactively' => [$this->createMakeDoctrineListenerTest()
            ->run(static function (MakerTestRunner $runner) {
                $output = $runner->runMaker([], 'FooListener --no-interaction', allowedToFail: true);

                self::assertStringContainsString('The "event" argument is required in non-interactive mode.', $output);
                self::assertFileDoesNotExist($runner->getPath('src/EventListener/FooListener.php'));
            }),
        ];
    }

    protected function getMakerClass(): string
    {
        return MakeDoctrineListener::class;
    }
}
