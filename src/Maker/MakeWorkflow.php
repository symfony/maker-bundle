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

use Doctrine\ORM\Mapping\ClassMetadata;
use Symfony\Bundle\MakerBundle\ConsoleStyle;
use Symfony\Bundle\MakerBundle\DependencyBuilder;
use Symfony\Bundle\MakerBundle\Doctrine\DoctrineHelper;
use Symfony\Bundle\MakerBundle\Exception\RuntimeCommandException;
use Symfony\Bundle\MakerBundle\FileManager;
use Symfony\Bundle\MakerBundle\Generator;
use Symfony\Bundle\MakerBundle\InputConfiguration;
use Symfony\Bundle\MakerBundle\Str;
use Symfony\Bundle\MakerBundle\Util\ClassSource\Model\ClassData;
use Symfony\Bundle\MakerBundle\Util\ClassSource\Model\ClassProperty;
use Symfony\Bundle\MakerBundle\Util\ClassSourceManipulator;
use Symfony\Bundle\MakerBundle\Util\CliOutputHelper;
use Symfony\Bundle\MakerBundle\Validator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Workflow\Attribute\AsWorkflow;
use Symfony\Component\Workflow\Attribute\Transition;
use Symfony\Component\Workflow\Workflow;
use Symfony\Component\Workflow\WorkflowTrait;

/**
 * @internal
 */
final class MakeWorkflow extends AbstractMaker
{
    // the default marking store of a workflow keeps the place of each subject in this property
    private const MARKING_PROPERTY = 'marking';

    // the names end up in PHP code: as strings, and as constants for the transitions
    private const NAME_PATTERN = '/^[a-zA-Z][a-zA-Z0-9_]*$/';

    public function __construct(
        private readonly FileManager $fileManager,
        private readonly DoctrineHelper $doctrineHelper,
        private readonly Generator $generator,
    ) {
    }

    public static function getCommandName(): string
    {
        return 'make:workflow';
    }

    public static function getCommandDescription(): string
    {
        return 'Create a new workflow class';
    }

    public function configureCommand(Command $command, InputConfiguration $inputConfig): void
    {
        $command
            ->addArgument('name', InputArgument::OPTIONAL, \sprintf('The name of the workflow class (e.g. <fg=yellow>%sWorkflow</>)', Str::asClassName(Str::getRandomTerm())))
            ->addArgument('subject', InputArgument::OPTIONAL, 'The class of the objects that go through the workflow (e.g. <fg=yellow>BlogPost</>)')
            ->addOption('transition', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Add a transition without being asked for it: <fg=yellow>name:from:to</> (e.g. <fg=yellow>publish:reviewed:published</>). Repeat the option for each transition')
            ->setHelp($this->getHelpFileContents('MakeWorkflow.txt'))
        ;

        $inputConfig->setArgumentAsNonInteractive('subject');
    }

    public function configureDependencies(DependencyBuilder $dependencies): void
    {
        $dependencies->addClassDependency(
            Workflow::class,
            'workflow'
        );
    }

    public function interact(InputInterface $input, ConsoleStyle $io, Command $command): void
    {
        // no question is worth asking if the answers cannot be used
        self::checkAttributesAreSupported();

        if (null === $input->getArgument('subject')) {
            $question = new Question($command->getDefinition()->getArgument('subject')->getDescription());
            $question->setValidator(function (?string $subject) {
                $this->getSubjectClass(Validator::notBlank($subject));

                return $subject;
            });
            $question->setAutocompleterValues($this->doctrineHelper->getEntitiesForAutocomplete());
            $question->setMaxAttempts(3);

            $input->setArgument('subject', $io->askQuestion($question));
        }

        if ($input->getOption('transition')) {
            return;
        }

        $io->writeln('');
        $io->text([
            'A transition moves the subjects from a place to another.',
            'The subjects start in the first place you enter.',
        ]);

        $transitions = [];
        $places = [];
        $lastPlace = null;

        while (true) {
            $io->writeln('');

            $name = $io->ask(
                $transitions ? 'Add another transition? Enter its name (or press <return> to stop adding transitions)' : 'New transition name (e.g. <fg=yellow>publish</>)',
                null,
                static function (?string $name) use ($transitions) {
                    if (null !== $name) {
                        return self::validateName($name, 'transition');
                    }

                    // the first transition cannot be skipped
                    return $transitions ? null : throw new RuntimeCommandException('A workflow needs at least one transition.');
                }
            );

            if (null === $name) {
                break;
            }

            $from = $io->askQuestion(self::createPlaceQuestion(\sprintf('From which place does the "%s" transition start?', $name), $lastPlace, $places));
            $to = $io->askQuestion(self::createPlaceQuestion(\sprintf('To which place does the "%s" transition lead?', $name), null, $places));

            $transitions[] = \sprintf('%s:%s:%s', $name, $from, $to);
            $places = array_values(array_unique([...$places, $from, $to]));
            $lastPlace = $to;
        }

        $input->setOption('transition', $transitions);
    }

    public function generate(InputInterface $input, ConsoleStyle $io, Generator $generator): void
    {
        self::checkAttributesAreSupported();

        $name = $input->getArgument('name');
        $subject = $input->getArgument('subject');

        if (!$name || !$subject) {
            throw new RuntimeCommandException('Pass the name of the class and the class of its subjects, e.g. "make:workflow BlogPublishingWorkflow BlogPost", when the command runs without asking.');
        }

        $transitions = self::parseTransitions($input->getOption('transition'));
        $subjectClass = $this->getSubjectClass($subject);

        $workflowClassNameDetails = $generator->createClassNameDetails($name, 'Workflow\\', 'Workflow');
        $workflowClassData = ClassData::create(
            class: $workflowClassNameDetails->getFullName(),
            useStatements: [AsWorkflow::class, Transition::class, WorkflowTrait::class],
        );
        $workflowClassData->addUseStatement($subjectClass, 'Subject');

        $generator->generateClassFromClassData($workflowClassData, 'workflow/Workflow.tpl.php', [
            'subject_class' => $workflowClassData->getUseStatementShortName($subjectClass),
            'transitions' => $transitions,
        ]);

        $markingStep = $this->addMarkingProperty($subjectClass, $io, $generator);

        $generator->writeChanges();

        $this->writeSuccessMessage($io);

        $workflowClass = $workflowClassData->getClassName();

        $io->text(array_values(array_filter([
            'Next:',
            $markingStep,
            \sprintf(
                '- Inject <info>%s</info> in a service or a controller and apply a transition: <info>$%s->apply($%s, %s::%s)</info>',
                $workflowClassData->getFullClassName(),
                Str::asLowerCamelCase($workflowClass),
                Str::asLowerCamelCase(Str::getShortClassName($subjectClass)),
                $workflowClass,
                array_key_first($transitions),
            ),
            'Find the documentation at <fg=yellow>https://symfony.com/doc/current/workflow.html</>',
        ])));
    }

    private static function checkAttributesAreSupported(): void
    {
        if (!class_exists(AsWorkflow::class)) {
            throw new RuntimeCommandException('The "make:workflow" command requires symfony/workflow 8.2 or higher, which provides the #[AsWorkflow] attribute.');
        }
    }

    /**
     * @param string[] $places
     */
    private static function createPlaceQuestion(string $question, ?string $default, array $places): Question
    {
        $question = new Question($question, $default);
        $question->setValidator(static fn (?string $place) => self::validateName($place, 'place'));
        $question->setAutocompleterValues($places);

        return $question;
    }

    private static function validateName(?string $name, string $type): string
    {
        if (!preg_match(self::NAME_PATTERN, $name ?? '')) {
            throw new RuntimeCommandException(\sprintf('"%s" is not a valid %s name: use letters, digits and underscores, starting with a letter.', $name, $type));
        }

        return $name;
    }

    /**
     * Groups the "name:from:to" definitions by transition, under the name of its constant.
     *
     * @param string[] $definitions
     *
     * @return array<string, array{name: string, arcs: list<array{string, string}>}>
     */
    private static function parseTransitions(array $definitions): array
    {
        if (!$definitions) {
            throw new RuntimeCommandException('Pass at least one transition, e.g. "--transition=publish:reviewed:published", when the command runs without asking.');
        }

        $transitions = [];

        foreach ($definitions as $definition) {
            $parts = explode(':', $definition);

            if (3 !== \count($parts)) {
                throw new RuntimeCommandException(\sprintf('The transition "%s" must be written as "name:from:to", e.g. "publish:reviewed:published".', $definition));
            }

            [$name, $from, $to] = $parts;
            self::validateName($name, 'transition');
            self::validateName($from, 'place');
            self::validateName($to, 'place');

            $constant = strtoupper(Str::asSnakeCase($name));

            if ('CLASS' === $constant) {
                throw new RuntimeCommandException('A transition cannot be named "class": its constant would conflict with "::class".');
            }

            if (isset($transitions[$constant]) && $transitions[$constant]['name'] !== $name) {
                throw new RuntimeCommandException(\sprintf('The "%s" and "%s" transitions would have the same constant: %s.', $transitions[$constant]['name'], $name, $constant));
            }

            $transitions[$constant]['name'] = $name;

            // a transition of a state machine with several input places repeats the attribute
            if (!\in_array([$from, $to], $transitions[$constant]['arcs'] ?? [], true)) {
                $transitions[$constant]['arcs'][] = [$from, $to];
            }
        }

        return $transitions;
    }

    /**
     * @return class-string
     */
    private function getSubjectClass(string $subject): string
    {
        $subjectClass = $this->generator->createClassNameDetails($subject, 'Entity\\')->getFullName();

        if (!class_exists($subjectClass) && !interface_exists($subjectClass)) {
            throw new RuntimeCommandException(\sprintf('The "%s" class does not exist.', $subjectClass));
        }

        return $subjectClass;
    }

    /**
     * Adds the property where the workflow keeps the place of the subjects, and returns the step left to the user.
     */
    private function addMarkingProperty(string $subjectClass, ConsoleStyle $io, Generator $generator): ?string
    {
        $subject = new \ReflectionClass($subjectClass);

        if ($subject->hasProperty(self::MARKING_PROPERTY) || $subject->hasMethod('get'.ucfirst(self::MARKING_PROPERTY))) {
            return null;
        }

        $path = $subject->getFileName();
        $isEntity = $this->isEntity($subjectClass);

        // an interface, a class of a dependency, or an entity mapped without attributes cannot receive the property here
        if ($subject->isInterface() || false === $path || $this->fileManager->isPathInVendor($path) || ($isEntity && !$this->doctrineHelper->doesClassUsesAttributes($subjectClass))) {
            return \sprintf('- Add a <info>%s</info> property, with its getter and setter, to <info>%s</info>: the workflow keeps the place of each subject in it', self::MARKING_PROPERTY, $subjectClass);
        }

        $manipulator = new ClassSourceManipulator(sourceCode: $this->fileManager->getFileContents($path));
        $manipulator->setIo($io);

        // a subject has no place until the workflow gives it the initial one
        if ($isEntity) {
            $manipulator->addEntityField(new ClassProperty(propertyName: self::MARKING_PROPERTY, type: 'string', length: 255, nullable: true));
        } else {
            $manipulator->addProperty(name: self::MARKING_PROPERTY, defaultValue: null, propertyType: '?string');
            $manipulator->addGetter(self::MARKING_PROPERTY, 'string', true);
            $manipulator->addSetter(self::MARKING_PROPERTY, 'string', true);
        }

        $generator->dumpFile($path, $manipulator->getSourceCode());

        if (!$isEntity) {
            return null;
        }

        return \sprintf('- The new <info>%s</info> property of <info>%s</info> keeps the place of each subject: run <info>%s make:migration</info> to add its column', self::MARKING_PROPERTY, $subjectClass, CliOutputHelper::getCommandPrefix());
    }

    private function isEntity(string $class): bool
    {
        return $this->doctrineHelper->isClassAMappedEntity($class) && $this->doctrineHelper->getMetadata($class) instanceof ClassMetadata;
    }
}
