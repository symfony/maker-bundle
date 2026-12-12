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

use Symfony\Bundle\MakerBundle\Maker\MakeVoter;
use Symfony\Bundle\MakerBundle\Test\MakerTestCase;
use Symfony\Bundle\MakerBundle\Test\MakerTestRunner;
use Symfony\Component\Yaml\Yaml;

class MakeVoterTest extends MakerTestCase
{
    protected function getMakerClass(): string
    {
        return MakeVoter::class;
    }

    public static function getTestDetails(): \Generator
    {
        yield 'it_makes_voter' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->runMaker(
                    [
                        // voter class name
                        'FooBar',
                    ]
                );

                // the deprecations of PHP itself, such as passing null to a string function
                self::assertDoesNotMatchRegularExpression('/^\[\w+\] Deprecated: /m', $runner->getExecutedMakerProcess()->getErrorOutput());

                $expectedVoterPath = self::getExpectedVoterPath($runner, 'FooBarVoter.php');
                $generatedVoter = $runner->getPath('src/Security/Voter/FooBarVoter.php');

                self::assertSame(file_get_contents($expectedVoterPath), file_get_contents($generatedVoter));
            }),
        ];

        yield 'it_makes_voter_not_final' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->writeFile(
                    'config/packages/dev/maker.yaml',
                    Yaml::dump(['when@dev' => ['maker' => ['generate_final_classes' => false]]])
                );

                $runner->runMaker(
                    [
                        // voter class name
                        'FooBar',
                    ]
                );

                $expectedVoterPath = self::getExpectedVoterPath($runner, 'not_final_FooBarVoter.php');
                $generatedVoter = $runner->getPath('src/Security/Voter/FooBarVoter.php');

                self::assertSame(file_get_contents($expectedVoterPath), file_get_contents($generatedVoter));
            }),
        ];
    }

    private static function getExpectedVoterPath(MakerTestRunner $runner, string $fileName): string
    {
        // since Symfony 8.3, the voter abstains when the user isn't logged in
        if (80300 <= $runner->getSymfonyVersion()) {
            $fileName = str_replace('FooBarVoter.php', 'abstaining_FooBarVoter.php', $fileName);
        }

        return \dirname(__DIR__).'/fixtures/make-voter/expected/'.$fileName;
    }
}
