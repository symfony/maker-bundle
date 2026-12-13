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

use Symfony\Bundle\MakerBundle\Maker\MakeCrud;
use Symfony\Bundle\MakerBundle\Test\MakerTestCase;
use Symfony\Bundle\MakerBundle\Test\MakerTestRunner;
use Symfony\Component\Yaml\Yaml;

class MakeCrudTest extends MakerTestCase
{
    protected function getMakerClass(): string
    {
        return MakeCrud::class;
    }

    public static function getTestDetails(): \Generator
    {
        yield 'it_generates_basic_crud' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-crud/SweetFood.php',
                    'src/Entity/SweetFood.php'
                );

                $output = $runner->runMaker([
                    'SweetFood', // entity class name
                    '',          // default controller,
                    'n',         // Generate Tests
                ]);

                self::assertStringContainsString('src/Controller/SweetFoodController.php', $output);
                self::assertStringContainsString('src/Form/SweetFoodType.php', $output);

                self::runCrudTest($runner, 'it_generates_basic_crud.php');
            }),
        ];

        yield 'it_asks_again_when_entity_class_is_blank' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-crud/SweetFood.php',
                    'src/Entity/SweetFood.php'
                );

                // a blank entity class name triggers a validation error, then re-asks the question
                $output = $runner->runMaker([
                    '',          // blank entity class name,
                    'SweetFood', // entity class name
                    '',          // default controller,
                    'n',         // Generate Tests
                ]);

                self::assertStringContainsString('src/Controller/SweetFoodController.php', $output);
                self::assertStringContainsString('src/Form/SweetFoodType.php', $output);

                self::runCrudTest($runner, 'it_generates_basic_crud.php');
            }),
        ];

        yield 'it_generates_crud_with_custom_controller' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-crud/SweetFood.php',
                    'src/Entity/SweetFood.php'
                );

                $output = $runner->runMaker([
                    'SweetFood',                // entity class name
                    'SweetFoodAdminController', // default controller,
                    'y',                        // Generate Tests
                ]);

                self::assertStringContainsString('src/Controller/SweetFoodAdminController.php', $output);
                self::assertStringContainsString('src/Form/SweetFoodType.php', $output);

                self::runCrudTest($runner, 'it_generates_crud_with_custom_controller.php');
            }),
        ];

        yield 'it_generates_crud_non_interactively_with_a_controller_class' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-crud/SweetFood.php',
                    'src/Entity/SweetFood.php'
                );

                $output = $runner->runMaker(
                    [],
                    '--no-interaction SweetFood --controller-class=SweetFoodAdminController'
                );

                self::assertStringContainsString('src/Controller/SweetFoodAdminController.php', $output);
                self::assertStringContainsString(
                    'class SweetFoodAdminController',
                    file_get_contents($runner->getPath('src/Controller/SweetFoodAdminController.php'))
                );

                self::runCrudTest($runner, 'it_generates_crud_with_custom_controller.php');
            }),
        ];

        yield 'it_generates_crud_non_interactively_without_a_controller_class' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-crud/SweetFood.php',
                    'src/Entity/SweetFood.php'
                );

                // the name the interactive mode offers as its default, without being asked for it
                $output = $runner->runMaker([], '--no-interaction SweetFood');

                self::assertStringContainsString('src/Controller/SweetFoodController.php', $output);

                self::runCrudTest($runner, 'it_generates_basic_crud.php');
            }),
        ];

        yield 'it_generates_crud_for_an_identifier_that_is_not_named_id' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-crud/SweetFood-custom-identifier.php',
                    'src/Entity/SweetFood.php'
                );

                $runner->runMaker([], '--no-interaction SweetFood --with-tests');

                $controller = file_get_contents($runner->getPath('src/Controller/SweetFoodController.php'));

                // the parameter is mapped to the argument of the action: only "id" is looked up as the identifier,
                // and Symfony 8.0 no longer guesses which field of the entity another parameter stands for
                self::assertStringContainsString("#[Route('/{reference:sweetFood}', name: 'app_sweet_food_show', methods: ['GET'])]", $controller);
                self::assertStringContainsString("#[Route('/{reference:sweetFood}/edit', name: 'app_sweet_food_edit', methods: ['GET', 'POST'])]", $controller);
                self::assertStringContainsString("#[Route('/{reference:sweetFood}', name: 'app_sweet_food_delete', methods: ['POST'])]", $controller);

                self::assertStringContainsString('$fixture->getReference()', file_get_contents($runner->getPath('tests/Controller/SweetFoodControllerTest.php')));

                // runs the generated test too
                self::runCrudTest($runner, 'it_generates_basic_crud.php');
            }),
        ];

        yield 'it_generates_crud_with_tests' => [self::buildMakerTest()
            ->addExtraDependencies('symfony/test-pack')
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-crud/SweetFood.php',
                    'src/Entity/SweetFood.php'
                );

                $output = $runner->runMaker([
                    'SweetFood', // Entity Class Name
                    '',          // Default Controller,
                    'y',         // Generate Tests
                ]);

                self::assertStringContainsString('src/Controller/SweetFoodController.php', $output);
                self::assertStringContainsString('src/Form/SweetFoodType.php', $output);
                self::assertStringContainsString('tests/Controller/SweetFoodControllerTest.php', $output);

                self::runCrudTest($runner, 'it_generates_basic_crud.php');
            }),
        ];

        yield 'it_generates_crud_with_tests_when_phpunit_is_not_installed' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-crud/SweetFood.php',
                    'src/Entity/SweetFood.php'
                );

                // Simulate a project without PHPUnit installed: generating tests must not crash.
                $runner->writeFile(
                    'remove_phpunit.php',
                    '<?php $config = json_decode(file_get_contents("composer.json"), true); unset($config["require-dev"]["phpunit/phpunit"]); file_put_contents("composer.json", json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));',
                );
                $runner->runProcess('php remove_phpunit.php && composer update --no-interaction && rm remove_phpunit.php');

                $output = $runner->runMaker([
                    'SweetFood', // Entity Class Name
                    '',          // Default Controller,
                    'y',         // Generate Tests
                ]);

                self::assertStringContainsString('src/Controller/SweetFoodController.php', $output);
                self::assertStringContainsString('src/Form/SweetFoodType.php', $output);
                self::assertStringContainsString('tests/Controller/SweetFoodControllerTest.php', $output);
                self::assertStringContainsString('symfony/test-pack', $output);
            }),
        ];

        yield 'it_generates_correct_class_methods' => [self::buildMakerTest()
            ->addExtraDependencies('symfony/test-pack')
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-crud/Foo.php',
                    'src/Entity/Foo.php'
                );

                $output = $runner->runMaker([
                    'Foo', // Entity Class Name
                    '',    // Default Controller,
                    'y',   // Generate Tests
                ]);

                self::assertStringContainsString('src/Controller/FooController.php', $output);
                self::assertStringContainsString('src/Form/FooType.php', $output);
                self::assertStringContainsString('tests/Controller/FooControllerTest.php', $output);

                self::runCrudTest($runner, 'it_generates_correct_class_methods.php');
            }),
        ];

        yield 'it_generates_crud_custom_repository_with_test' => [self::buildMakerTest()
            ->addExtraDependencies('symfony/test-pack')
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-crud/SweetFoodCustomRepository.php',
                    'src/Entity/SweetFood.php'
                );

                $runner->copy(
                    'make-crud/SweetFoodRepository.php',
                    'src/Repository/SweetFoodRepository.php'
                );

                $output = $runner->runMaker([
                    'SweetFood', // Entity Class Name
                    '',          // Default Controller,
                    'y',         // Generate Tests
                ]);

                self::assertStringContainsString('src/Controller/SweetFoodController.php', $output);
                self::assertStringContainsString('src/Form/SweetFoodType.php', $output);
                self::assertStringContainsString('tests/Controller/SweetFoodControllerTest.php', $output);

                self::runCrudTest($runner, 'it_generates_basic_crud.php');
            }),
        ];

        yield 'it_generates_crud_with_custom_root_namespace' => [self::buildMakerTest()
            ->changeRootNamespace('Custom')
            ->run(static function (MakerTestRunner $runner) {
                $runner->writeFile(
                    'config/packages/dev/maker.yaml',
                    Yaml::dump(['maker' => ['root_namespace' => 'Custom']])
                );

                // Symfony 6.2 sets the path and namespace for router resources
                $runner->modifyYamlFile('config/routes.yaml', static function (array $config) {
                    if (!isset($config['controllers']['resource']['namespace'])) {
                        return $config;
                    }

                    $config['controllers']['resource']['namespace'] = 'Custom\Controller';

                    return $config;
                });

                $runner->copy(
                    'make-crud/SweetFood-custom-namespace.php',
                    'src/Entity/SweetFood.php'
                );

                $output = $runner->runMaker([
                    'SweetFood', // entity class name
                    '',          // default controller,
                    'n',         // Generate Tests
                ]);

                self::assertStringContainsString('src/Controller/SweetFoodController.php', $output);
                self::assertStringContainsString('src/Form/SweetFoodType.php', $output);

                self::runCrudTest($runner, 'it_generates_crud_with_custom_root_namespace.php');
            }),
        ];

        yield 'it_generates_crud_using_custom_repository' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-crud/SweetFoodCustomRepository.php',
                    'src/Entity/SweetFood.php'
                );
                $runner->copy(
                    'make-crud/SweetFoodRepository.php',
                    'src/Repository/SweetFoodRepository.php'
                );

                $output = $runner->runMaker([
                    'SweetFood', // entity class name
                    '',          // default controller,
                    'n',         // Generate Tests
                ]);

                self::assertStringContainsString('src/Controller/SweetFoodController.php', $output);
                self::assertStringContainsString('src/Form/SweetFoodType.php', $output);

                self::runCrudTest($runner, 'it_generates_basic_crud.php');
                self::assertFileEquals(
                    \sprintf('%s/fixtures/make-crud/expected/WithCustomRepository.php', \dirname(__DIR__)),
                    $runner->getPath('src/Controller/SweetFoodController.php')
                );
            }),
        ];

        yield 'it_generates_crud_with_csrf_attribute' => [self::buildMakerTest()
            // the attribute needs the SecurityBundle, and the ExpressionLanguage for its id
            ->addExtraDependencies('symfony/security-bundle', 'symfony/expression-language')
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-crud/SweetFood.php',
                    'src/Entity/SweetFood.php'
                );

                $output = $runner->runMaker([], '--no-interaction SweetFood');

                self::assertStringContainsString('src/Controller/SweetFoodController.php', $output);

                $controller = file_get_contents($runner->getPath('src/Controller/SweetFoodController.php'));

                // the attribute is only used once the controller can receive the InvalidCsrfTokenException (Symfony 8.2)
                $attributeSource = file_get_contents($runner->getPath('vendor/symfony/security-http/Attribute/IsCsrfTokenValid.php'));

                if (str_contains($attributeSource, 'RecoverableAttribute')) {
                    self::assertStringContainsString('use Symfony\\Component\\Security\\Http\\Attribute\\IsCsrfTokenValid;', $controller);
                    self::assertStringContainsString('use Symfony\\Component\\Security\\Http\\Exception\\InvalidCsrfTokenException;', $controller);
                    self::assertStringContainsString(
                        "#[IsCsrfTokenValid(new Expression('\"delete\" ~ args[\"sweetFood\"].getId()'))]\n    public function delete(SweetFood \$sweetFood, EntityManagerInterface \$entityManager, ?InvalidCsrfTokenException \$invalidCsrfToken = null)",
                        $controller
                    );
                    self::assertStringContainsString('if (null === $invalidCsrfToken) {', $controller);
                    self::assertStringNotContainsString('isCsrfTokenValid(', $controller);
                    self::assertStringNotContainsString('$request->getPayload()', $controller);
                } else {
                    self::assertStringNotContainsString('IsCsrfTokenValid', $controller);
                    self::assertStringContainsString("if (\$this->isCsrfTokenValid('delete'.\$sweetFood->getId(), \$request->getPayload()->getString('_token'))) {", $controller);
                }

                self::runCrudTest($runner, 'it_generates_crud_with_csrf_attribute.php');
            }),
        ];

        yield 'it_generates_crud_without_csrf_attribute_when_expression_language_is_missing' => [self::buildMakerTest()
            ->addExtraDependencies('symfony/security-bundle')
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-crud/SweetFood.php',
                    'src/Entity/SweetFood.php'
                );

                $output = $runner->runMaker([], '--no-interaction SweetFood');

                self::assertStringContainsString('src/Controller/SweetFoodController.php', $output);

                // the attribute's id is an Expression, so the action keeps checking the token itself
                $controller = file_get_contents($runner->getPath('src/Controller/SweetFoodController.php'));
                self::assertStringNotContainsString('IsCsrfTokenValid', $controller);
                self::assertStringContainsString("if (\$this->isCsrfTokenValid('delete'.\$sweetFood->getId(), \$request->getPayload()->getString('_token'))) {", $controller);

                self::runCrudTest($runner, 'it_generates_crud_with_csrf_attribute.php');
            }),
        ];

        yield 'it_generates_crud_with_date_point_fields' => [self::buildMakerTest()
            // the "date_point", "day_point" and "time_point" types are registered when the Clock component is installed
            ->addExtraDependencies('symfony/clock')
            ->run(static function (MakerTestRunner $runner) {
                $runner->runConsole('make:entity', [], '--no-interaction SweetFood --field=title:string --field=bakedAt:date_point --field=bestBefore:day_point --field=servedAt:time_point');

                $runner->runMaker([], '--no-interaction SweetFood');

                $form = file_get_contents($runner->getPath('src/Form/SweetFoodType.php'));

                // the form type guessers do not know these types: each one gets the field that matches what it stores
                self::assertStringContainsString("->add('bakedAt', DateTimeType::class, [\n                'input' => 'date_point',", $form);
                self::assertStringContainsString("->add('bestBefore', DateType::class, [\n                'input' => 'date_point',", $form);
                self::assertStringContainsString("->add('servedAt', TimeType::class, [\n                'input' => 'date_point',", $form);

                $index = file_get_contents($runner->getPath('templates/sweet_food/index.html.twig'));

                self::assertStringContainsString("{{ sweet_food.bakedAt ? sweet_food.bakedAt|date('Y-m-d H:i:s') : '' }}", $index);
                self::assertStringContainsString("{{ sweet_food.bestBefore ? sweet_food.bestBefore|date('Y-m-d') : '' }}", $index);
                self::assertStringContainsString("{{ sweet_food.servedAt ? sweet_food.servedAt|date('H:i:s') : '' }}", $index);

                self::runCrudTest($runner, 'it_generates_crud_with_date_point_fields.php');
            }),
        ];

        yield 'it_generates_crud_with_enum_fields' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-entity/entities/attributes/Enum/Role-basic.php',
                    'src/Entity/Enum/Role.php'
                );

                $runner->runConsole('make:entity', [], '--no-interaction SweetFood --field=title:string --field=role:enum:Role');

                $runner->runMaker([], '--no-interaction SweetFood');

                $index = file_get_contents($runner->getPath('templates/sweet_food/index.html.twig'));

                self::assertStringContainsString("{{ sweet_food.role ? sweet_food.role.name : '' }}", $index);

                self::runCrudTest($runner, 'it_generates_crud_with_enum_fields.php');
            }),
        ];

        yield 'it_generates_crud_with_the_form_declared_on_the_entity' => [self::buildMakerTest()
            // the #[AsFormType] attribute exists since Symfony 8.2
            ->addRequiredPackageVersion('symfony/form', '>=8.2')
            ->addExtraDependencies('symfony/test-pack')
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-crud/SweetFood.php',
                    'src/Entity/SweetFood.php'
                );

                $output = $runner->runMaker([], '--no-interaction SweetFood --as-form-type --with-tests');

                self::assertStringContainsString('src/Entity/SweetFood.php', $output);
                self::assertStringNotContainsString('src/Form/', $output);
                self::assertFileEquals(
                    \sprintf('%s/fixtures/make-crud/expected/SweetFoodAsFormType.php', \dirname(__DIR__)),
                    $runner->getPath('src/Entity/SweetFood.php')
                );

                // the entity class is the form type
                $controller = file_get_contents($runner->getPath('src/Controller/SweetFoodController.php'));
                self::assertStringContainsString('$form = $this->createForm(SweetFood::class, $sweetFood);', $controller);

                // runs the generated tests too
                self::runCrudTest($runner, 'it_generates_basic_crud.php');
            }),
        ];

        yield 'it_does_not_declare_the_form_on_the_entity_before_symfony_8_2' => [self::buildMakerTest()
            ->addRequiredPackageVersion('symfony/form', '<8.2')
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-crud/SweetFood.php',
                    'src/Entity/SweetFood.php'
                );

                $runner->runMaker([], '--no-interaction SweetFood --as-form-type', true);

                // the option is only declared since Symfony 8.2
                self::assertStringContainsString('The "--as-form-type" option does not exist.', $runner->getExecutedMakerProcess()->getErrorOutput());
                self::assertFileDoesNotExist($runner->getPath('src/Controller/SweetFoodController.php'));
                self::assertFileEquals(\dirname(__DIR__).'/fixtures/make-crud/SweetFood.php', $runner->getPath('src/Entity/SweetFood.php'));
            }),
        ];

        yield 'it_generates_crud_with_no_base_template' => [self::buildMakerTest()
            ->run(static function (MakerTestRunner $runner) {
                $runner->copy(
                    'make-crud/SweetFood.php',
                    'src/Entity/SweetFood.php'
                );

                $runner->deleteFile('templates/base.html.twig');

                $output = $runner->runMaker([
                    'SweetFood', // entity class name
                    '',          // default controller,
                    'n',         // Generate Tests
                ]);

                self::assertStringContainsString('src/Controller/SweetFoodController.php', $output);
                self::assertStringContainsString('src/Form/SweetFoodType.php', $output);

                self::runCrudTest($runner, 'it_generates_basic_crud.php');
            }),
        ];
    }

    private static function runCrudTest(MakerTestRunner $runner, string $filename): void
    {
        $runner->copy(
            'make-crud/tests/'.$filename,
            'tests/GeneratedCrudControllerTest.php'
        );

        $runner->configureDatabase();
        $runner->runTests();
    }
}
