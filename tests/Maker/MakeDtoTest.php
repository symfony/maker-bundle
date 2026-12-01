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

use Symfony\Bundle\MakerBundle\Maker\MakeDto;
use Symfony\Bundle\MakerBundle\Test\MakerTestCase;
use Symfony\Bundle\MakerBundle\Test\MakerTestRunner;

class MakeDtoTest extends MakerTestCase
{
    private const EXPECTED_PATH = __DIR__.'/../fixtures/make-dto/expected/';

    protected function getMakerClass(): string
    {
        return MakeDto::class;
    }

    public static function getTestDetails(): \Generator
    {
        yield 'it_generates_a_dto' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $output = $runner->runMaker([
                    // DTO class name
                    'ContactInput',
                ]);

                self::assertStringContainsString('src/Controller/Input/ContactInput.php', $output);
                self::assertStringContainsString('#[MapRequestPayload] ContactInput $contactInput', $output);
                self::assertFileEquals(self::EXPECTED_PATH.'ContactInput.php', $runner->getPath('src/Controller/Input/ContactInput.php'));
            }),
        ];

        yield 'it_generates_a_dto_non_interactively' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->runMaker([], 'ContactInput --no-interaction');

                self::assertFileEquals(self::EXPECTED_PATH.'ContactInput.php', $runner->getPath('src/Controller/Input/ContactInput.php'));
            }),
        ];

        yield 'it_generates_the_dto_of_a_form_with_the_forms' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                // as the help shows, a full class name puts the DTO next to the form that uses it
                $runner->runMaker([], '"\App\Form\Input\ContactInput" --no-interaction');

                self::assertFileExists($runner->getPath('src/Form/Input/ContactInput.php'));
                self::assertStringContainsString('namespace App\Form\Input;', file_get_contents($runner->getPath('src/Form/Input/ContactInput.php')));
            }),
        ];

        yield 'it_generates_a_dto_with_the_fields_of_an_entity' => [self::buildMakerTest()
            ->addExtraDependencies('orm')
            ->run(static function (MakerTestRunner $runner) {
                self::copyEntities($runner);

                $output = $runner->runMaker([
                    // DTO class name
                    'ProductInput',
                    // entity
                    'Product',
                ]);

                self::assertStringContainsString('composer require symfony/object-mapper', $output);
                self::assertFileEquals(self::EXPECTED_PATH.'ProductInput.php', $runner->getPath('src/Controller/Input/ProductInput.php'));

                self::runDtoTest($runner, 'it_validates_the_dto.php');
            }),
        ];

        yield 'it_generates_a_dto_with_the_fields_of_an_entity_non_interactively' => [self::buildMakerTest()
            ->addExtraDependencies('orm')
            ->run(static function (MakerTestRunner $runner) {
                self::copyEntities($runner);

                $runner->runMaker([], 'ProductInput Product --no-interaction');

                self::assertFileEquals(self::EXPECTED_PATH.'ProductInput.php', $runner->getPath('src/Controller/Input/ProductInput.php'));
            }),
        ];

        yield 'it_maps_the_dto_to_the_entity_with_the_object_mapper' => [self::buildMakerTest()
            // the object mapper writes the private properties of the entity through their setters
            ->addExtraDependencies('orm', 'symfony/object-mapper', 'symfony/property-access')
            ->run(static function (MakerTestRunner $runner) {
                self::copyEntities($runner);

                $output = $runner->runMaker([], 'ProductInput Product --no-interaction');

                self::assertStringContainsString('ObjectMapperInterface::map()', $output);
                self::assertFileEquals(self::EXPECTED_PATH.'ProductInputMappedToTheEntity.php', $runner->getPath('src/Controller/Input/ProductInput.php'));

                self::runDtoTest($runner, 'it_maps_the_dto_to_the_entity.php');
            }),
        ];

        yield 'it_rejects_a_class_that_is_not_an_entity' => [self::buildMakerTest()
            ->addExtraDependencies('orm')
            ->run(static function (MakerTestRunner $runner) {
                self::copyEntities($runner);

                $output = $runner->runMaker([], 'ProductInput "\App\Enum\ProductStatus" --no-interaction', allowedToFail: true);

                self::assertStringContainsString('The class "App\Enum\ProductStatus" is not a Doctrine entity.', $output);
                self::assertFileDoesNotExist($runner->getPath('src/Controller/Input/ProductInput.php'));
            }),
        ];

        yield 'it_requires_a_name_non_interactively' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $output = $runner->runMaker([], '--no-interaction', allowedToFail: true);

                self::assertStringContainsString('The "name" argument is required when the command runs without asking.', $output);
                self::assertDirectoryDoesNotExist($runner->getPath('src/Controller/Input'));
            }),
        ];
    }

    private static function copyEntities(MakerTestRunner $runner): void
    {
        $runner->copy('make-dto/Product.php', 'src/Entity/Product.php');
        $runner->copy('make-dto/Category.php', 'src/Entity/Category.php');
        $runner->copy('make-dto/ProductStatus.php', 'src/Enum/ProductStatus.php');
    }

    private static function runDtoTest(MakerTestRunner $runner, string $filename): void
    {
        $runner->copy('make-dto/tests/'.$filename, 'tests/GeneratedDtoTest.php');

        $runner->runTests();
    }
}
