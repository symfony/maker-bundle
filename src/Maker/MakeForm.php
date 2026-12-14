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
use Symfony\Bundle\MakerBundle\ConsoleStyle;
use Symfony\Bundle\MakerBundle\DependencyBuilder;
use Symfony\Bundle\MakerBundle\Doctrine\DoctrineHelper;
use Symfony\Bundle\MakerBundle\Exception\RuntimeCommandException;
use Symfony\Bundle\MakerBundle\Generator;
use Symfony\Bundle\MakerBundle\InputConfiguration;
use Symfony\Bundle\MakerBundle\Renderer\FormTypeRenderer;
use Symfony\Bundle\MakerBundle\Str;
use Symfony\Bundle\MakerBundle\Util\ClassDetails;
use Symfony\Bundle\MakerBundle\Util\ClassNameDetails;
use Symfony\Bundle\MakerBundle\Validator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Attribute\AsFormType;
use Symfony\Component\Validator\Validation;

/**
 * @author Javier Eguiluz <javier.eguiluz@gmail.com>
 * @author Ryan Weaver <weaverryan@gmail.com>
 */
final class MakeForm extends AbstractMaker
{
    public function __construct(private DoctrineHelper $entityHelper, private FormTypeRenderer $formTypeRenderer)
    {
    }

    public static function getCommandName(): string
    {
        return 'make:form';
    }

    public static function getCommandDescription(): string
    {
        return 'Create a new form class';
    }

    public function configureCommand(Command $command, InputConfiguration $inputConfig): void
    {
        $command
            ->addArgument('name', InputArgument::OPTIONAL, \sprintf('The name of the form class (e.g. <fg=yellow>%sType</>)', Str::asClassName(Str::getRandomTerm())))
            ->addArgument('bound-class', InputArgument::OPTIONAL, 'The name of Entity or fully qualified model class name that the new form will be bound to (empty for none)')
            ->setHelp($this->getHelpFileContents('MakeForm.txt'))
        ;

        // the #[AsFormType] attribute exists since Symfony 8.2
        if (class_exists(AsFormType::class)) {
            $command->addOption('as-form-type', null, InputOption::VALUE_NONE, 'Declare the form on the class given as name with the #[AsFormType] attribute instead of generating a form type class');
        }

        // with --as-form-type, the name is the class to declare the form on: the question is not the same
        $inputConfig->setArgumentAsNonInteractive('name');
        $inputConfig->setArgumentAsNonInteractive('bound-class');
    }

    public function interact(InputInterface $input, ConsoleStyle $io, Command $command): void
    {
        $entities = $this->entityHelper->getEntitiesForAutocomplete();

        if (self::isAsFormType($input)) {
            if (!$input->getArgument('name')) {
                $question = new Question('The name of Entity or fully qualified model class name to declare the form on');
                $question->setValidator(static fn ($answer) => Validator::existsOrNull(Validator::notBlank($answer), $entities));
                $question->setAutocompleterValues($entities);
                $question->setMaxAttempts(3);

                $input->setArgument('name', $io->askQuestion($question));
            }

            return;
        }

        if (!$input->getArgument('name')) {
            $input->setArgument('name', $io->ask($command->getDefinition()->getArgument('name')->getDescription(), null, Validator::notBlank(...)));
        }

        if (null === $input->getArgument('bound-class')) {
            $argument = $command->getDefinition()->getArgument('bound-class');

            $question = new Question($argument->getDescription());
            $question->setValidator(static fn ($answer) => Validator::existsOrNull($answer, $entities));
            $question->setAutocompleterValues($entities);
            $question->setMaxAttempts(3);

            $input->setArgument('bound-class', $io->askQuestion($question));
        }
    }

    public function generate(InputInterface $input, ConsoleStyle $io, Generator $generator): void
    {
        if (self::isAsFormType($input)) {
            $this->declareFormOnDataClass($input, $io, $generator);

            return;
        }

        $formClassNameDetails = $generator->createClassNameDetails(
            $input->getArgument('name'),
            'Form\\',
            'Type'
        );

        $formFields = ['field_name' => null];

        $boundClass = $input->getArgument('bound-class');
        $boundClassDetails = null;

        if (null !== $boundClass) {
            $boundClassDetails = $generator->createClassNameDetails(
                $boundClass,
                'Entity\\'
            );

            $formFields = $this->getFormFields($boundClassDetails);
        }

        $this->formTypeRenderer->render(
            $formClassNameDetails,
            $formFields,
            $boundClassDetails
        );

        $generator->writeChanges();

        $this->writeSuccessMessage($io);

        $io->text([
            'Next: Add fields to your form and start using it.',
            'Find the documentation at <fg=yellow>https://symfony.com/doc/current/forms.html</>',
        ]);
    }

    /**
     * Declares the form on the class given as name, which becomes the form type, instead of generating a form type class.
     */
    private function declareFormOnDataClass(InputInterface $input, ConsoleStyle $io, Generator $generator): void
    {
        if (!$name = $input->getArgument('name')) {
            throw new RuntimeCommandException('Pass the class to declare the form on as name, e.g. "make:form SweetFood --as-form-type".');
        }

        if (null !== $input->getArgument('bound-class')) {
            throw new RuntimeCommandException('The --as-form-type option declares the form on the class given as name: do not pass a bound class.');
        }

        $dataClassDetails = $generator->createClassNameDetails($name, 'Entity\\');

        Validator::classExists($dataClassDetails->getFullName(), \sprintf('The "%s" class does not exist: the --as-form-type option declares the form on an existing class.', $dataClassDetails->getFullName()));

        $this->formTypeRenderer->renderOnDataClass($dataClassDetails, $this->getFormFields($dataClassDetails));

        $generator->writeChanges();

        $this->writeSuccessMessage($io);

        $io->text([
            \sprintf('Next: Create the form with <fg=yellow>$this->createForm(%s::class)</> and add #[FormField] to the other properties it needs.', $dataClassDetails->getShortName()),
            'Find the documentation at <fg=yellow>https://symfony.com/doc/current/forms.html</>',
        ]);
    }

    /**
     * The --as-form-type option is only declared when the #[AsFormType] attribute exists (Symfony 8.2+).
     */
    private static function isAsFormType(InputInterface $input): bool
    {
        return $input->hasOption('as-form-type') && $input->getOption('as-form-type');
    }

    /**
     * @return array<string, array<string, mixed>|null> The options of the fields of the form, null when the type and its options are guessed
     */
    private function getFormFields(ClassNameDetails $boundClassDetails): array
    {
        $doctrineEntityDetails = $this->entityHelper->createDoctrineDetails($boundClassDetails->getFullName());

        if (null !== $doctrineEntityDetails) {
            return $doctrineEntityDetails->getFormFields();
        }

        return (new ClassDetails($boundClassDetails->getFullName()))->getFormFields();
    }

    public function configureDependencies(DependencyBuilder $dependencies): void
    {
        $dependencies->addClassDependency(
            AbstractType::class,
            // technically only form is needed, but the user will *probably* also want validation
            'form'
        );

        $dependencies->addClassDependency(
            Validation::class,
            'validator',
            // add as an optional dependency: the user *probably* wants validation
            false
        );

        $dependencies->addClassDependency(
            DoctrineBundle::class,
            'orm',
            false
        );
    }
}
