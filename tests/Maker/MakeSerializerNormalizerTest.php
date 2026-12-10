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

use Symfony\Bundle\MakerBundle\Maker\MakeSerializerNormalizer;
use Symfony\Bundle\MakerBundle\Test\MakerTestCase;
use Symfony\Bundle\MakerBundle\Test\MakerTestRunner;
use Symfony\Component\Yaml\Yaml;

class MakeSerializerNormalizerTest extends MakerTestCase
{
    protected function getMakerClass(): string
    {
        return MakeSerializerNormalizer::class;
    }

    public static function getTestDetails(): \Generator
    {
        yield 'it_makes_serializer_normalizer' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $output = $runner->runMaker(
                    ['FooBarNormalizer']
                );

                self::assertStringContainsString('Success', $output);

                self::assertFileEquals(
                    \dirname(__DIR__).'/fixtures/make-serializer-normalizer/FooBarNormalizer.php',
                    $runner->getPath('src/Serializer/Normalizer/FooBarNormalizer.php')
                );
            }),
        ];

        yield 'it_makes_serializer_normalizer_with_existing_entity' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy('make-serializer-normalizer/EntityFixture.php', 'src/Entity/EntityFixture.php');

                $output = $runner->runMaker(
                    ['EntityFixture']
                );

                self::assertStringContainsString('Success', $output);

                self::assertFileEquals(
                    \dirname(__DIR__).'/fixtures/make-serializer-normalizer/EntityFixtureNormalizer.php',
                    $runner->getPath('src/Serializer/Normalizer/EntityFixtureNormalizer.php')
                );
            }),
        ];

        yield 'it_makes_a_non_final_serializer_normalizer' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->writeFile(
                    'config/packages/dev/maker.yaml',
                    Yaml::dump(['when@dev' => ['maker' => ['generate_final_classes' => false]]])
                );

                $runner->runMaker(['FooBarNormalizer']);

                $normalizerContents = file_get_contents($runner->getPath('src/Serializer/Normalizer/FooBarNormalizer.php'));

                self::assertStringContainsString("\nclass FooBarNormalizer implements NormalizerInterface\n", $normalizerContents);
                self::assertStringNotContainsString('final', $normalizerContents);
            }),
        ];
    }
}
