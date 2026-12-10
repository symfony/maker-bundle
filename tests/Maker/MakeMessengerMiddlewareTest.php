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

use Symfony\Bundle\MakerBundle\Maker\MakeMessengerMiddleware;
use Symfony\Bundle\MakerBundle\Test\MakerTestCase;
use Symfony\Bundle\MakerBundle\Test\MakerTestRunner;
use Symfony\Component\Yaml\Yaml;

class MakeMessengerMiddlewareTest extends MakerTestCase
{
    protected function getMakerClass(): string
    {
        return MakeMessengerMiddleware::class;
    }

    public static function getTestDetails(): \Generator
    {
        yield 'it_generates_messenger_middleware' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $output = $runner->runMaker(
                    [
                        // middleware name
                        'CustomMiddleware',
                    ]);

                self::assertFileExists($runner->getPath('src/Middleware/CustomMiddleware.php'));
                self::assertStringContainsString('final class CustomMiddleware implements MiddlewareInterface', file_get_contents($runner->getPath('src/Middleware/CustomMiddleware.php')));
                self::assertMiddlewareIsAddedToBus($runner, $output, '*');
            }),
        ];

        yield 'it_generates_messenger_middleware_non_interactively' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $output = $runner->runMaker([], 'CustomMiddleware --no-interaction');

                self::assertFileExists($runner->getPath('src/Middleware/CustomMiddleware.php'));
                self::assertMiddlewareIsAddedToBus($runner, $output, '*');
            }),
        ];

        yield 'it_generates_a_non_final_messenger_middleware' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->writeFile(
                    'config/packages/dev/maker.yaml',
                    Yaml::dump(['when@dev' => ['maker' => ['generate_final_classes' => false]]])
                );

                $runner->runMaker([], 'CustomMiddleware --no-interaction');

                $middlewareContents = file_get_contents($runner->getPath('src/Middleware/CustomMiddleware.php'));

                self::assertStringContainsString("\nclass CustomMiddleware implements MiddlewareInterface", $middlewareContents);
                self::assertStringNotContainsString('final', $middlewareContents);
            }),
        ];

        yield 'it_generates_messenger_middleware_for_a_bus_non_interactively' => [self::buildMakerTest()
            // the #[AsMessageMiddleware] attribute exists since Symfony 8.2
            ->addRequiredPackageVersion('symfony/messenger', '>=8.2')
            ->run(static function (MakerTestRunner $runner) {
                $output = $runner->runMaker([], 'CustomMiddleware --bus=messenger.bus.default --no-interaction');

                self::assertMiddlewareIsAddedToBus($runner, $output, 'messenger.bus.default');
            }),
        ];

        yield 'it_asks_for_the_bus_when_there_are_several' => [self::buildMakerTest()
            ->addRequiredPackageVersion('symfony/messenger', '>=8.2')
            ->run(static function (MakerTestRunner $runner) {
                $runner->writeFile(
                    'config/packages/messenger.yaml',
                    <<<EOF
                        messenger:
                            default_bus: command.bus
                            buses:
                                command.bus: ~
                                query.bus: ~
                        EOF
                );

                $output = $runner->runMaker([
                    'CustomMiddleware',
                    2, // query.bus, after "*" and command.bus
                ]);

                self::assertStringContainsString('Which bus do you want to add the middleware to?', $output);
                self::assertMiddlewareIsAddedToBus($runner, $output, 'query.bus');
            }),
        ];

        yield 'it_rejects_an_unknown_bus_non_interactively' => [self::buildMakerTest()
            ->addRequiredPackageVersion('symfony/messenger', '>=8.2')
            ->run(static function (MakerTestRunner $runner) {
                $output = $runner->runMaker([], 'CustomMiddleware --bus=does_not_exist --no-interaction', allowedToFail: true);

                self::assertStringContainsString('The bus "does_not_exist" does not exist', $output);
                self::assertStringContainsString('messenger.bus.default', $output);
                self::assertFileDoesNotExist($runner->getPath('src/Middleware/CustomMiddleware.php'));
            }),
        ];

        yield 'it_rejects_the_bus_option_without_the_attribute' => [self::buildMakerTest()
            ->addRequiredPackageVersion('symfony/messenger', '<8.2')
            ->run(static function (MakerTestRunner $runner) {
                $output = $runner->runMaker([], 'CustomMiddleware --bus=messenger.bus.default --no-interaction', allowedToFail: true);

                self::assertStringContainsString('requires symfony/messenger 8.2', $output);
                self::assertFileDoesNotExist($runner->getPath('src/Middleware/CustomMiddleware.php'));
            }),
        ];
    }

    private static function assertMiddlewareIsAddedToBus(MakerTestRunner $runner, string $output, string $bus): void
    {
        $middlewareContents = file_get_contents($runner->getPath('src/Middleware/CustomMiddleware.php'));

        // before Symfony 8.2, a middleware cannot add itself to a bus
        if ($runner->getSymfonyVersion() < 80200) {
            self::assertStringNotContainsString('AsMessageMiddleware', $middlewareContents);
            self::assertStringContainsString('Add the middleware to your config/packages/messenger.yaml file', $output);

            return;
        }

        self::assertStringContainsString(\sprintf("#[AsMessageMiddleware(bus: '%s')]", $bus), $middlewareContents);
        self::assertStringNotContainsString('config/packages/messenger.yaml', $output);

        $runner->copy(
            'make-messenger-middleware/tests/it_adds_the_middleware_to_the_bus.php',
            'tests/GeneratedMiddlewareTest.php'
        );

        $runner->runTests();
    }
}
