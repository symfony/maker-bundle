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

use Symfony\Bundle\MakerBundle\Maker\MakeForm;
use Symfony\Bundle\MakerBundle\Test\MakerTestCase;
use Symfony\Bundle\MakerBundle\Test\MakerTestRunner;

class MakeFormTest extends MakerTestCase
{
    protected function getMakerClass(): string
    {
        return MakeForm::class;
    }

    public static function getTestDetails(): \Generator
    {
        yield 'it_generates_basic_form' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->runMaker([
                    // form name
                    'FooBar',
                    '',
                ]);

                self::runFormTest($runner, 'it_generates_basic_form.php');
            }),
        ];

        yield 'it_generates_form_with_entity' => [self::buildMakerTest()
            ->addExtraDependencies('orm')
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-form/Property.php',
                    'src/Entity/Property.php'
                );
                $runner->copy(
                    'make-form/SourFood.php',
                    'src/Entity/SourFood.php'
                );

                $runner->runMaker([
                    // Entity name
                    'SourFoodType',
                    'SourFood',
                ]);

                self::runFormTest($runner, 'it_generates_form_with_entity.php');
            }),
        ];

        yield 'it_generates_form_with_non_entity_dto' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-form/TaskData.php',
                    'src/Form/Data/TaskData.php'
                );

                $runner->runMaker([
                    // Entity name
                    'TaskType',
                    '\\App\\Form\\Data\\TaskData',
                ]);

                self::runFormTest($runner, 'it_generates_form_with_non_entity_dto.php');
            }),
        ];

        yield 'it_generates_form_with_single_table_inheritance_entity' => [self::buildMakerTest()
            ->addExtraDependencies('orm')
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-form/inheritance/Food.php',
                    'src/Entity/Food.php'
                );
                $runner->copy(
                    'make-form/inheritance/SourFood.php',
                    'src/Entity/SourFood.php'
                );

                $runner->runMaker([
                    // Entity name
                    'SourFoodType',
                    'SourFood',
                ]);

                self::runFormTest($runner, 'it_generates_form_with_single_table_inheritance_entity.php');
            }),
        ];

        yield 'it_generates_form_with_many_to_one_relation' => [self::buildMakerTest()
            ->addExtraDependencies('orm')
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-form/relation_one_to_many/Book.php',
                    'src/Entity/Book.php'
                );
                $runner->copy(
                    'make-form/relation_one_to_many/Author.php',
                    'src/Entity/Author.php'
                );

                $runner->runMaker([
                    // Entity name
                    'BookType',
                    'Book',
                ]);

                self::runFormTest($runner, 'it_generates_form_with_many_to_one_relation.php');
            }),
        ];
        yield 'it_generates_form_with_one_to_many_relation' => [self::buildMakerTest()
            ->addExtraDependencies('orm')
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-form/relation_one_to_many/Book.php',
                    'src/Entity/Book.php'
                );
                $runner->copy(
                    'make-form/relation_one_to_many/Author.php',
                    'src/Entity/Author.php'
                );

                $runner->runMaker([
                    // Entity name
                    'AuthorType',
                    'Author',
                ]);

                self::runFormTest($runner, 'it_generates_form_with_one_to_many_relation.php');
            }),
        ];
        yield 'it_generates_form_with_many_to_many_relation' => [self::buildMakerTest()
            ->addExtraDependencies('orm')
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-form/relation_many_to_many/Book.php',
                    'src/Entity/Book.php'
                );
                $runner->copy(
                    'make-form/relation_many_to_many/Library.php',
                    'src/Entity/Library.php'
                );

                $runner->runMaker([
                    // Entity name
                    'BookType',
                    'Book',
                ]);

                self::runFormTest($runner, 'it_generates_form_with_many_to_many_relation.php');
            }),
        ];
        yield 'it_generates_form_with_one_to_one_relation' => [self::buildMakerTest()
            ->addExtraDependencies('orm')
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-form/relation_one_to_one/Librarian.php',
                    'src/Entity/Librarian.php'
                );
                $runner->copy(
                    'make-form/relation_one_to_one/Library.php',
                    'src/Entity/Library.php'
                );

                $runner->runMaker([
                    // Entity name
                    'LibraryType',
                    'Library',
                ]);

                self::runFormTest($runner, 'it_generates_form_with_one_to_one_relation.php');
            }),
        ];
        yield 'it_generates_form_with_embeddable_entity' => [self::buildMakerTest()
            ->addExtraDependencies('orm')
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-form/embeddable/Food.php',
                    'src/Entity/Food.php'
                );
                $runner->copy(
                    'make-form/embeddable/Receipt.php',
                    'src/Entity/Receipt.php'
                );

                $runner->runMaker([
                    // Entity name
                    'FoodType',
                    'Food',
                ]);

                self::runFormTest($runner, 'it_generates_form_with_embeddable_entity.php');
            }),
        ];

        yield 'it_declares_the_form_on_the_entity' => [self::buildMakerTest()
            // the #[AsFormType] attribute exists since Symfony 8.2
            ->addRequiredPackageVersion('symfony/form', '>=8.2')
            ->addExtraDependencies('orm')
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy('make-form/as_form_type', '');

                $output = $runner->runMaker([
                    // the class to declare the form on
                    'Book',
                ], '--as-form-type');

                self::assertStringContainsString('src/Entity/Book.php', $output);
                self::assertFileDoesNotExist($runner->getPath('src/Form/BookType.php'));
                self::assertFileEquals(
                    \sprintf('%s/fixtures/make-form/expected/BookAsFormType.php', \dirname(__DIR__)),
                    $runner->getPath('src/Entity/Book.php')
                );

                self::runFormTest($runner, 'it_declares_the_form_on_the_entity.php');

                // the class cannot declare a second form
                $output = $runner->runMaker([], '--no-interaction --as-form-type Book', true);

                self::assertStringContainsString('The "App\Entity\Book" class already declares a form with the #[AsFormType] attribute.', preg_replace('/\s+/', ' ', $output));
            }),
        ];

        yield 'it_declares_the_form_on_a_non_entity_dto' => [self::buildMakerTest()
            ->addRequiredPackageVersion('symfony/form', '>=8.2')
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-form/TaskData.php',
                    'src/Form/Data/TaskData.php'
                );
                $runner->copy(
                    'make-form/as_form_type/config/services_test.yaml',
                    'config/services_test.yaml'
                );

                // the class given as name is the one the form is bound to
                $output = $runner->runMaker([], '--no-interaction --as-form-type TaskType \\\\App\\\\Form\\\\Data\\\\TaskData', true);

                self::assertStringContainsString('The --as-form-type option declares the form on the class given as name: do not pass a bound class.', preg_replace('/\s+/', ' ', $output));
                self::assertFileEquals(\dirname(__DIR__).'/fixtures/make-form/TaskData.php', $runner->getPath('src/Form/Data/TaskData.php'));

                $runner->runMaker([], '--no-interaction --as-form-type \\\\App\\\\Form\\\\Data\\\\TaskData');

                $dto = file_get_contents($runner->getPath('src/Form/Data/TaskData.php'));

                self::assertStringContainsString("#[AsFormType]\nclass TaskData", $dto);
                self::assertStringContainsString("    #[FormField]\n    public \$task;", $dto);
                self::assertStringContainsString("    #[FormField]\n    public \$dueDate;", $dto);

                self::runFormTest($runner, 'it_declares_the_form_on_a_non_entity_dto.php');
            }),
        ];

        yield 'it_does_not_declare_the_form_on_an_entity_with_inherited_fields' => [self::buildMakerTest()
            ->addRequiredPackageVersion('symfony/form', '>=8.2')
            ->addExtraDependencies('orm')
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-form/inheritance/Food.php',
                    'src/Entity/Food.php'
                );
                $runner->copy(
                    'make-form/inheritance/SourFood.php',
                    'src/Entity/SourFood.php'
                );

                $output = $runner->runMaker([], '--no-interaction --as-form-type SourFood', true);

                // the title field is a property of the parent class
                self::assertStringContainsString('The form cannot be declared on the "App\Entity\SourFood" class: the "title" property comes from a parent class or a trait.', preg_replace('/\s+/', ' ', $output));
                self::assertFileEquals(\dirname(__DIR__).'/fixtures/make-form/inheritance/SourFood.php', $runner->getPath('src/Entity/SourFood.php'));
            }),
        ];

        yield 'it_does_not_declare_the_form_on_a_class_in_vendor' => [self::buildMakerTest()
            ->addRequiredPackageVersion('symfony/form', '>=8.2')
            ->run(static function (MakerTestRunner $runner) {
                $vendorFile = $runner->getPath('vendor/symfony/form/FormError.php');
                $vendorSource = file_get_contents($vendorFile);

                $output = $runner->runMaker([], '--no-interaction --as-form-type \\\\Symfony\\\\Component\\\\Form\\\\FormError', true);

                self::assertStringContainsString('The form cannot be declared on the "Symfony\Component\Form\FormError" class, which lives in vendor/.', preg_replace('/\s+/', ' ', $output));
                self::assertSame($vendorSource, file_get_contents($vendorFile));
            }),
        ];

        yield 'it_does_not_declare_the_form_on_the_data_class_before_symfony_8_2' => [self::buildMakerTest()
            ->addRequiredPackageVersion('symfony/form', '<8.2')
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-form/TaskData.php',
                    'src/Form/Data/TaskData.php'
                );

                $runner->runMaker([], '--no-interaction --as-form-type \\\\App\\\\Form\\\\Data\\\\TaskData', true);

                // the option is only declared since Symfony 8.2
                self::assertStringContainsString('The "--as-form-type" option does not exist.', $runner->getExecutedMakerProcess()->getErrorOutput());
                self::assertFileEquals(\dirname(__DIR__).'/fixtures/make-form/TaskData.php', $runner->getPath('src/Form/Data/TaskData.php'));
            }),
        ];
    }

    private static function runFormTest(MakerTestRunner $runner, string $filename): void
    {
        $runner->copy(
            'make-form/tests/'.$filename,
            'tests/GeneratedFormTest.php'
        );

        $runner->configureDatabase();
        $runner->runTests();
    }
}
