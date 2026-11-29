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

use Symfony\Bundle\MakerBundle\Maker\MakeTest;
use Symfony\Bundle\MakerBundle\Test\MakerTestCase;
use Symfony\Bundle\MakerBundle\Test\MakerTestDetails;
use Symfony\Bundle\MakerBundle\Test\MakerTestRunner;

class MakeTestTest extends MakerTestCase
{
    protected function getMakerClass(): string
    {
        return MakeTest::class;
    }

    public static function getTestDetails(): \Generator
    {
        yield 'it_makes_TestCase_type' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->runMaker(
                    [
                        // type
                        'TestCase',
                        // class name
                        'FooBar',
                    ]
                );

                $runner->runTests();
            }),
        ];

        yield 'it_makes_KernelTestCase_type' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-test/basic_setup',
                    ''
                );

                $runner->runMaker(
                    [
                        // type
                        'KernelTestCase',
                        // functional test class name
                        'FooBar',
                    ]
                );

                $runner->runTests();
            }),
        ];

        yield 'it_makes_WebTestCase_type' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-test/basic_setup',
                    ''
                );

                $runner->runMaker(
                    [
                        // type
                        'WebTestCase',
                        // functional test class name
                        'FooBar',
                    ]
                );

                $runner->runTests();
            }),
        ];

        yield 'it_makes_TestCase_type_with_api_platform_5' => [self::buildMakerTest()
            ->addExtraDependencies('api')
            // API Platform 5 deprecates the ApiTestCase class of its Symfony bridge, which extends the one
            // of the api-platform/test package: it cannot be loaded when that package is not installed
            ->addRequiredPackageVersion('api-platform/symfony', '>=5.0')
            ->run(static function (MakerTestRunner $runner) {
                $output = $runner->runMaker([], 'TestCase FooBar --no-interaction');

                self::assertStringContainsString('Success', $output);

                $runner->runTests();
            }),
        ];

        yield 'it_rejects_ApiTestCase_type_without_the_test_package_of_api_platform_5' => [self::buildMakerTest()
            ->addExtraDependencies('api')
            ->addRequiredPackageVersion('api-platform/symfony', '>=5.0')
            ->run(static function (MakerTestRunner $runner) {
                $output = $runner->runMaker([], 'ApiTestCase FooBar --no-interaction', allowedToFail: true);

                self::assertStringContainsString('composer require api-platform/test --dev', $output);
                self::assertFileDoesNotExist($runner->getPath('tests/FooBarTest.php'));
            }),
        ];

        yield 'it_makes_PantherTestCase_type' => [self::getPantherTest()
            ->addExtraDependencies('panther')
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-test/basic_setup',
                    ''
                );

                // Panther serves the app under PANTHER_APP_ENV, which its recipe sets to "panther",
                // and the Symfony 8 skeleton refuses any environment its kernel does not list
                $runner->replaceInFile(
                    'src/Kernel.php',
                    "return ['prod', 'dev', 'test'];",
                    "return ['prod', 'dev', 'test', 'panther'];",
                    allowNotFound: true
                );

                $runner->runMaker(
                    [
                        // type
                        'PantherTestCase',
                        // functional test class name
                        'FooBar',
                    ]
                );

                $runner->runProcess('composer require --dev dbrekelmans/bdi');
                $runner->runProcess('php vendor/dbrekelmans/bdi/bdi detect drivers');

                $runner->runTests();
            }),
        ];
    }

    protected static function getPantherTest(): MakerTestDetails
    {
        return self::buildMakerTest()
            ->skipTest(
                message: 'Panther test skipped - MAKER_SKIP_PANTHER_TEST set to TRUE.',
                skipped: getenv('MAKER_SKIP_PANTHER_TEST')
            );
    }
}
