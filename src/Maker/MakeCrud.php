<?php

/*
 * This file is part of the Symfony MakerBundle package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Bundle\MakerBundle\Maker;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\Inflector\Inflector;
use Doctrine\Inflector\InflectorFactory;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Bundle\MakerBundle\ConsoleStyle;
use Symfony\Bundle\MakerBundle\DependencyBuilder;
use Symfony\Bundle\MakerBundle\Doctrine\DoctrineHelper;
use Symfony\Bundle\MakerBundle\Exception\RuntimeCommandException;
use Symfony\Bundle\MakerBundle\Generator;
use Symfony\Bundle\MakerBundle\InputConfiguration;
use Symfony\Bundle\MakerBundle\Maker\Common\CanGenerateTestsTrait;
use Symfony\Bundle\MakerBundle\Renderer\FormTypeRenderer;
use Symfony\Bundle\MakerBundle\Str;
use Symfony\Bundle\MakerBundle\Util\ClassSource\Model\ClassData;
use Symfony\Bundle\MakerBundle\Validator;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Attribute\AsFormType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RecoverableAttribute;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Exception\InvalidCsrfTokenException;
use Symfony\Component\Validator\Validation;

/**
 * @author Sadicov Vladimir <sadikoff@gmail.com>
 */
final class MakeCrud extends AbstractMaker
{
    use CanGenerateTestsTrait;

    private Inflector $inflector;

    public function __construct(private DoctrineHelper $doctrineHelper, private FormTypeRenderer $formTypeRenderer)
    {
        $this->inflector = InflectorFactory::create()->build();
    }

    public static function getCommandName(): string
    {
        return 'make:crud';
    }

    public static function getCommandDescription(): string
    {
        return 'Create CRUD for Doctrine entity class';
    }

    public function configureCommand(Command $command, InputConfiguration $inputConfig): void
    {
        $command
            ->addArgument('entity-class', InputArgument::OPTIONAL, \sprintf('The class name of the entity to create CRUD (e.g. <fg=yellow>%s</>)', Str::asClassName(Str::getRandomTerm())))
            ->addOption('controller-class', null, InputOption::VALUE_REQUIRED, 'The class name of the controller to create (e.g. <fg=yellow>SweetFoodAdminController</>), defaults to the entity name plus "Controller"')
            ->addOption('as-form-type', null, InputOption::VALUE_NONE, 'Declare the form on the entity with the #[AsFormType] attribute (Symfony 8.2+) instead of generating a form type class')
            ->setHelp($this->getHelpFileContents('MakeCrud.txt'))
        ;

        $inputConfig->setArgumentAsNonInteractive('entity-class');
        $this->configureCommandWithTestsOption($command);
    }

    public function interact(InputInterface $input, ConsoleStyle $io, Command $command): void
    {
        if (null === $input->getArgument('entity-class')) {
            $argument = $command->getDefinition()->getArgument('entity-class');

            $entities = $this->doctrineHelper->getEntitiesForAutocomplete();

            $question = new Question($argument->getDescription());
            $question->setValidator(static fn ($answer) => Validator::entityExists($answer, $entities));
            $question->setAutocompleterValues($entities);

            $input->setArgument('entity-class', $io->askQuestion($question));
        }

        if (null === $input->getOption('controller-class')) {
            $defaultControllerClass = self::getDefaultControllerClass($input->getArgument('entity-class'));

            $input->setOption('controller-class', $io->ask(
                \sprintf('Choose a name for your controller class (e.g. <fg=yellow>%s</>)', $defaultControllerClass),
                $defaultControllerClass
            ));
        }

        $this->interactSetGenerateTests($input, $io);
    }

    public function generate(InputInterface $input, ConsoleStyle $io, Generator $generator): void
    {
        $asFormType = $input->getOption('as-form-type');

        if ($asFormType && !class_exists(AsFormType::class)) {
            throw new RuntimeCommandException('The --as-form-type option requires Symfony 8.2 or higher.');
        }

        $entityClassDetails = $generator->createClassNameDetails(
            Validator::entityExists($input->getArgument('entity-class'), $this->doctrineHelper->getEntitiesForAutocomplete()),
            'Entity\\'
        );

        $controllerClassName = $input->getOption('controller-class') ?? self::getDefaultControllerClass($input->getArgument('entity-class'));

        $entityDoctrineDetails = $this->doctrineHelper->createDoctrineDetails($entityClassDetails->getFullName());

        $repositoryVars = [];
        $repositoryClassName = EntityManagerInterface::class;

        if (null !== $entityDoctrineDetails->getRepositoryClass()) {
            $repositoryClassDetails = $generator->createClassNameDetails(
                '\\'.$entityDoctrineDetails->getRepositoryClass(),
                'Repository\\',
                'Repository'
            );

            $repositoryClassName = $repositoryClassDetails->getFullName();

            $repositoryVars = [
                'repository_full_class_name' => $repositoryClassName,
                'repository_class_name' => $repositoryClassDetails->getShortName(),
                'repository_var' => lcfirst($this->inflector->singularize($repositoryClassDetails->getShortName())),
            ];
        }

        $controllerClassDetails = $generator->createClassNameDetails(
            $controllerClassName,
            'Controller\\',
            'Controller'
        );

        $controllerClassData = ClassData::create(
            class: \sprintf('Controller\%s', $controllerClassName),
            suffix: 'Controller',
            extendsClass: AbstractController::class,
            useStatements: [
                $entityClassDetails->getFullName(),
                $repositoryClassName,
                AbstractController::class,
                Request::class,
                Response::class,
                Route::class,
            ],
        );

        // with #[AsFormType], the entity class is the form type
        $formClassDetails = null;
        $formClassName = $entityClassDetails->getShortName();

        if (!$asFormType) {
            $iter = 0;
            do {
                $formClassDetails = $generator->createClassNameDetails(
                    $entityClassDetails->getRelativeNameWithoutSuffix().($iter ?: '').'Type',
                    'Form\\',
                    'Type'
                );
                ++$iter;
            } while (class_exists($formClassDetails->getFullName()));

            $controllerClassData->addUseStatement($formClassDetails->getFullName());
            $formClassName = $formClassDetails->getShortName();
        }

        $entityVarPlural = lcfirst($this->inflector->pluralize($entityClassDetails->getShortName()));
        $entityVarSingular = lcfirst($this->inflector->singularize($entityClassDetails->getShortName()));

        $entityTwigVarPlural = Str::asTwigVariable($entityVarPlural);
        $entityTwigVarSingular = Str::asTwigVariable($entityVarSingular);

        $routeName = Str::asRouteName($controllerClassDetails->getRelativeNameWithoutSuffix());
        $templatesPath = Str::asFilePath($controllerClassDetails->getRelativeNameWithoutSuffix());

        $entityIdentifier = $entityDoctrineDetails->getIdentifier();
        // An "id" route parameter is looked up as the identifier of the entity. Any other parameter has to be mapped
        // to the argument of the action: Symfony 8.0 no longer guesses which field of the entity it stands for.
        $entityRouteParameter = 'id' === $entityIdentifier ? 'id' : \sprintf('%s:%s', $entityIdentifier, $entityVarSingular);

        if (EntityManagerInterface::class !== $repositoryClassName) {
            $controllerClassData->addUseStatement(EntityManagerInterface::class);
        }

        $generator->generateController(
            $controllerClassData->getFullClassName(),
            'crud/controller/Controller.tpl.php',
            array_merge([
                'class_data' => $controllerClassData,
                'entity_class_name' => $entityClassDetails->getShortName(),
                'form_class_name' => $formClassName,
                'route_path' => Str::asRoutePath($controllerClassDetails->getRelativeNameWithoutSuffix()),
                'route_name' => $routeName,
                'templates_path' => $templatesPath,
                'entity_var_plural' => $entityVarPlural,
                'entity_twig_var_plural' => $entityTwigVarPlural,
                'entity_var_singular' => $entityVarSingular,
                'entity_twig_var_singular' => $entityTwigVarSingular,
                'entity_identifier' => $entityIdentifier,
                'entity_route_parameter' => $entityRouteParameter,
                'use_csrf_attribute' => self::useCsrfAttribute($controllerClassData),
            ],
                $repositoryVars
            )
        );

        if (null === $formClassDetails) {
            $this->formTypeRenderer->renderOnDataClass($entityClassDetails, $entityDoctrineDetails->getFormFields());
        } else {
            $this->formTypeRenderer->render(
                $formClassDetails,
                $entityDoctrineDetails->getFormFields(),
                $entityClassDetails
            );
        }

        $templates = [
            '_delete_form' => [
                'route_name' => $routeName,
                'entity_twig_var_singular' => $entityTwigVarSingular,
                'entity_identifier' => $entityIdentifier,
            ],
            '_form' => [],
            'edit' => [
                'entity_class_name' => $entityClassDetails->getShortName(),
                'entity_twig_var_singular' => $entityTwigVarSingular,
                'entity_identifier' => $entityIdentifier,
                'route_name' => $routeName,
                'templates_path' => $templatesPath,
            ],
            'index' => [
                'entity_class_name' => $entityClassDetails->getShortName(),
                'entity_twig_var_plural' => $entityTwigVarPlural,
                'entity_twig_var_singular' => $entityTwigVarSingular,
                'entity_identifier' => $entityIdentifier,
                'entity_fields' => $entityDoctrineDetails->getDisplayFields(),
                'route_name' => $routeName,
            ],
            'new' => [
                'entity_class_name' => $entityClassDetails->getShortName(),
                'route_name' => $routeName,
                'templates_path' => $templatesPath,
            ],
            'show' => [
                'entity_class_name' => $entityClassDetails->getShortName(),
                'entity_twig_var_singular' => $entityTwigVarSingular,
                'entity_identifier' => $entityIdentifier,
                'entity_fields' => $entityDoctrineDetails->getDisplayFields(),
                'route_name' => $routeName,
                'templates_path' => $templatesPath,
            ],
        ];

        foreach ($templates as $template => $variables) {
            $generator->generateTemplate(
                $templatesPath.'/'.$template.'.html.twig',
                'crud/templates/'.$template.'.tpl.php',
                $variables
            );
        }

        if ($this->shouldGenerateTests($input)) {
            $testClassData = ClassData::create(
                class: \sprintf('Tests\Controller\%s', $entityClassDetails->getRelativeNameWithoutSuffix()),
                suffix: 'ControllerTest',
                extendsClass: WebTestCase::class,
                useStatements: [
                    $entityClassDetails->getFullName(),
                    WebTestCase::class,
                    KernelBrowser::class,
                    $repositoryClassName,
                    EntityRepository::class,
                ],
            );

            if (EntityManagerInterface::class !== $repositoryClassName) {
                $testClassData->addUseStatement(EntityManagerInterface::class);
            }

            $generator->generateClass(
                $testClassData->getFullClassName(),
                'crud/test/Test.EntityManager.tpl.php',
                [
                    'class_data' => $testClassData,
                    'entity_full_class_name' => $entityClassDetails->getFullName(),
                    'entity_class_name' => $entityClassDetails->getShortName(),
                    'entity_var_singular' => $entityVarSingular,
                    'entity_identifier' => $entityIdentifier,
                    'route_path' => Str::asRoutePath($controllerClassDetails->getRelativeNameWithoutSuffix()),
                    'route_name' => $routeName,
                    'form_fields' => $entityDoctrineDetails->getFormFields(),
                    'repository_class_name' => EntityManagerInterface::class,
                    'form_field_prefix' => strtolower(Str::asSnakeCase($entityTwigVarSingular)),
                ]
            );

            if (!class_exists(TestCase::class)) {
                $io->caution('You\'ll need to install the `symfony/test-pack` to execute the tests for your new controller.');
            }
        }

        $generator->writeChanges();

        $this->writeSuccessMessage($io);

        $io->text(\sprintf('Next: Check your new CRUD by going to <fg=yellow>%s/</>', Str::asRoutePath($controllerClassDetails->getRelativeNameWithoutSuffix())));
    }

    private static function getDefaultControllerClass(string $entityClass): string
    {
        return Str::asClassName(\sprintf('%s Controller', $entityClass));
    }

    /**
     * Whether the delete action declares #[IsCsrfTokenValid] instead of calling isCsrfTokenValid().
     *
     * The attribute is only used when the action can receive the InvalidCsrfTokenException
     * as an argument (Symfony 8.2+), so that an invalid token keeps redirecting to the
     * index instead of ending on an error page. The listener handling the attribute is
     * only wired by the SecurityBundle, and its id is an Expression, which needs the
     * ExpressionLanguage component.
     */
    private static function useCsrfAttribute(ClassData $controllerClassData): bool
    {
        if (!class_exists(SecurityBundle::class) || !class_exists(Expression::class) || !self::isCsrfTokenValidAttributeRecoverable()) {
            return false;
        }

        $controllerClassData->addUseStatement(Expression::class);
        $controllerClassData->addUseStatement(IsCsrfTokenValid::class);
        $controllerClassData->addUseStatement(InvalidCsrfTokenException::class);

        return true;
    }

    /**
     * Since Symfony 8.2, #[IsCsrfTokenValid] is a #[RecoverableAttribute]: the controller
     * can receive the InvalidCsrfTokenException as an argument instead of letting it bubble up.
     */
    private static function isCsrfTokenValidAttributeRecoverable(): bool
    {
        return class_exists(IsCsrfTokenValid::class)
            && class_exists(RecoverableAttribute::class)
            && [] !== (new \ReflectionClass(IsCsrfTokenValid::class))->getAttributes(RecoverableAttribute::class);
    }

    public function configureDependencies(DependencyBuilder $dependencies): void
    {
        $dependencies->addClassDependency(
            Route::class,
            'router'
        );

        $dependencies->addClassDependency(
            AbstractType::class,
            'form'
        );

        $dependencies->addClassDependency(
            Validation::class,
            'validator'
        );

        $dependencies->addClassDependency(
            TwigBundle::class,
            'twig-bundle'
        );

        $dependencies->addClassDependency(
            DoctrineBundle::class,
            'orm'
        );

        $dependencies->addClassDependency(
            CsrfTokenManager::class,
            'security-csrf'
        );
    }
}
