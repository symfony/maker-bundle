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

use Symfony\Bundle\MakerBundle\ConsoleStyle;
use Symfony\Bundle\MakerBundle\DependencyBuilder;
use Symfony\Bundle\MakerBundle\Exception\RuntimeCommandException;
use Symfony\Bundle\MakerBundle\Generator;
use Symfony\Bundle\MakerBundle\InputConfiguration;
use Symfony\Bundle\MakerBundle\Str;
use Symfony\Bundle\MakerBundle\Util\ClassSource\Model\ClassData;
use Symfony\Bundle\MakerBundle\Validator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Finder\Exception\DirectoryNotFoundException;
use Symfony\Component\Finder\Finder;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * @author Sébastien Jean <sebastien.jean76@gmail.com>
 */
final class MakeEvent extends AbstractMaker
{
    private const BUILTIN_TYPES = ['string', 'int', 'float', 'bool', 'array'];

    public function __construct(
        private readonly Generator $generator,
    ) {
    }

    public static function getCommandName(): string
    {
        return 'make:event';
    }

    public static function getCommandDescription(): string
    {
        return 'Create a new event class';
    }

    public function configureCommand(Command $command, InputConfiguration $inputConfig): void
    {
        $command
            ->addArgument('name', InputArgument::OPTIONAL, 'The name of the event class (e.g. <fg=yellow>OrderPlacedEvent</>)')
            ->addOption('property', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Add a property without being asked for it: <fg=yellow>name[:type][?]</> (e.g. <fg=yellow>order:Order</>). Repeat the option for each property')
            ->setHelp($this->getHelpFileContents('MakeEvent.txt'))
        ;
    }

    public function interact(InputInterface $input, ConsoleStyle $io, Command $command): void
    {
        // they were passed on the command line, asking for more would mix both ways of declaring them
        if ($input->getOption('property')) {
            return;
        }

        $io->text('Each property of the event is an argument of its constructor, with a getter for the listeners.');

        $definitions = [];
        $names = [];

        while (true) {
            $io->writeln('');
            $name = $io->ask('New property name (press <return> to stop adding properties)', null, static fn (?string $name): ?string => null === $name ? null : self::validatePropertyName($name, $names));

            if (null === $name) {
                break;
            }

            $type = $io->askQuestion($this->createTypeQuestion());

            // "?string" already says it
            if (!str_starts_with($type, '?') && $io->confirm('Can this property be null?', false)) {
                $type = '?'.$type;
            }

            $definitions[] = $name.':'.$type;
            $names[] = $name;
        }

        $input->setOption('property', $definitions);
    }

    public function generate(InputInterface $input, ConsoleStyle $io, Generator $generator): void
    {
        $name = trim((string) $input->getArgument('name'));

        if ('' === $name) {
            throw new RuntimeCommandException('The "name" argument is required when the command runs without asking.');
        }

        $eventClassData = ClassData::create(
            class: \sprintf('Event\%s', $name),
            suffix: 'Event',
            extendsClass: Event::class,
        );

        // PHP would only refuse it once the generated class is loaded
        Validator::validateClassName($eventClassData->getFullClassName());

        $properties = [];

        // all of them are parsed before anything is written
        foreach ($input->getOption('property') as $definition) {
            $properties[] = $this->parseDefinition($definition, $properties);
        }

        $generator->generateClassFromClassData(
            $eventClassData,
            'event/Event.tpl.php',
            [
                'properties' => array_map(static fn (array $property): array => [
                    'name' => $property['name'],
                    'type' => ($property['nullable'] ? '?' : '').self::importType($eventClassData, $property['type']),
                    'getter' => self::getGetterName($property['name'], $property['type']),
                ], $properties),
            ]
        );

        $generator->writeChanges();

        $this->writeSuccessMessage($io);

        $io->text([
            \sprintf('Next: Dispatch the event with <fg=yellow>$dispatcher->dispatch(new %s(%s))</>', $eventClassData->getClassName(), implode(', ', array_map(static fn (array $property): string => '$'.$property['name'], $properties))),
            \sprintf('      Then, listen to it with <fg=yellow>php bin/console make:listener %sListener "%s"</>', $eventClassData->getClassName(withoutSuffix: true), $eventClassData->getFullClassName()),
            'Find the documentation at <fg=yellow>https://symfony.com/doc/current/event_dispatcher.html#creating-and-dispatching-custom-events</>',
        ]);
    }

    public function configureDependencies(DependencyBuilder $dependencies): void
    {
    }

    /**
     * Parses <name>[:<type>][?], where the type defaults to "string". The "?" makes the property nullable, and can also
     * lead the type as it does in PHP: "coupon:?string".
     *
     * @param list<array{name: string, type: string, nullable: bool}> $declared parsed so far
     *
     * @return array{name: string, type: string, nullable: bool}
     */
    private function parseDefinition(string $definition, array $declared): array
    {
        $head = trim($definition);

        if ($nullable = str_ends_with($head, '?')) {
            $head = substr($head, 0, -1);
        }

        [$name, $type] = explode(':', $head, 2) + [1 => ''];

        if (str_starts_with($type, '?')) {
            $nullable = true;
            $type = substr($type, 1);
        }

        if ('' === $name) {
            throw new RuntimeCommandException(\sprintf('The definition "%s" is missing a property name.', $definition));
        }

        return [
            'name' => self::validatePropertyName($name, array_column($declared, 'name')),
            'type' => $this->resolveType('' === $type ? 'string' : $type),
            'nullable' => $nullable,
        ];
    }

    /**
     * @param list<string> $declared the names already taken
     */
    private static function validatePropertyName(string $name, array $declared): string
    {
        // a promoted property is a parameter of the constructor, which PHP refuses to name $this
        if (!Str::isValidPhpVariableName($name) || 'this' === $name) {
            throw new RuntimeCommandException(\sprintf('"%s" is not a valid PHP property name.', $name));
        }

        if (\in_array($name, $declared, true)) {
            throw new RuntimeCommandException(\sprintf('The "%s" property already exists.', $name));
        }

        return $name;
    }

    private function createTypeQuestion(): Question
    {
        $question = new Question('Type (a PHP type or a class name)', 'string');
        $question->setAutocompleterValues(array_values(array_unique([
            ...self::BUILTIN_TYPES,
            ...array_map(Str::getShortClassName(...), $this->findProjectClasses()),
        ])));
        $question->setValidator(function (?string $type): string {
            $type = (string) $type;

            // throws on an unknown type, which is then asked again
            $this->resolveType(str_starts_with($type, '?') ? substr($type, 1) : $type);

            return $type;
        });

        return $question;
    }

    /**
     * @return string one of the built-in types, or the name of a class, an interface or an enum
     */
    private function resolveType(string $type): string
    {
        if (\in_array(strtolower($type), self::BUILTIN_TYPES, true)) {
            return strtolower($type);
        }

        if (str_contains($type, '\\')) {
            $candidates = [ltrim($type, '\\')];
        } else {
            // a short name saves escaping backslashes in the shell; the classes of the project
            // come first, a global class such as DateTimeImmutable otherwise
            $candidates = array_filter(
                $this->findProjectClasses(),
                static fn (string $class): bool => 0 === strcasecmp(Str::getShortClassName($class), $type),
            ) ?: [$type];
        }

        // an enum is a class too
        $classes = array_values(array_filter($candidates, static fn (string $class): bool => class_exists($class) || interface_exists($class)));

        if (!$classes) {
            throw new RuntimeCommandException(\sprintf('Invalid type "%s", use one of "%s", or a class, an interface or an enum.', $type, implode('", "', self::BUILTIN_TYPES)));
        }

        if (1 < \count($classes)) {
            throw new RuntimeCommandException(\sprintf('The class "%s" is ambiguous, use its full name: "%s".', $type, implode('", "', $classes)));
        }

        // as declared, whatever the case it was written in
        return (new \ReflectionClass($classes[0]))->getName();
    }

    /**
     * @return list<string> the classes of "src/", named after their file the way PSR-4 autoloads them
     */
    private function findProjectClasses(): array
    {
        try {
            $files = (new Finder())->files()->in($this->generator->getRootDirectory().'/src')->name('*.php')->sortByName();
        } catch (DirectoryNotFoundException) {
            return [];
        }

        $classes = [];

        foreach ($files as $file) {
            $classes[] = $this->generator->getRootNamespace().'\\'.strtr(substr($file->getRelativePathname(), 0, -4), '/', '\\');
        }

        return $classes;
    }

    /**
     * @return string the type as the generated class writes it
     */
    private static function importType(ClassData $classData, string $type): string
    {
        if (\in_array($type, self::BUILTIN_TYPES, true)) {
            return $type;
        }

        // a global class is written as is, as in \DateTimeImmutable
        if (!str_contains($type, '\\')) {
            return '\\'.$type;
        }

        if (!$classData->hasUseStatement($type)) {
            // a short name that is taken, by the parent class say, is prefixed with the namespace: "EntityEvent"
            $classData->addUseStatement($type, Str::getShortClassName(Str::getNamespace($type)));
        }

        return $classData->getUseStatementShortName($type);
    }

    private static function getGetterName(string $name, string $type): string
    {
        if ('bool' !== $type) {
            return 'get'.Str::asCamelCase($name);
        }

        // a boolean reads as a question, which its name may already ask: "isPaid", "hasCoupon"
        if (preg_match('/^(is|has)[^a-z]/', $name)) {
            return Str::asLowerCamelCase($name);
        }

        return 'is'.Str::asCamelCase($name);
    }
}
