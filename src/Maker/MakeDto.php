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
use Symfony\Bundle\MakerBundle\Generator;
use Symfony\Bundle\MakerBundle\InputConfiguration;
use Symfony\Bundle\MakerBundle\Str;
use Symfony\Bundle\MakerBundle\Util\ClassSource\Model\ClassData;
use Symfony\Bundle\MakerBundle\Util\ClassSource\Model\ClassProperty;
use Symfony\Bundle\MakerBundle\Validator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\ObjectMapper\Attribute\Map;
use Symfony\Component\Validator\Validation;

/**
 * @internal
 */
final class MakeDto extends AbstractMaker
{
    public function __construct(private readonly DoctrineHelper $doctrineHelper)
    {
    }

    public static function getCommandName(): string
    {
        return 'make:dto';
    }

    public static function getCommandDescription(): string
    {
        return 'Create a new DTO class, optionally with the fields of an entity';
    }

    public function configureCommand(Command $command, InputConfiguration $inputConfig): void
    {
        $command
            ->addArgument('name', InputArgument::OPTIONAL, \sprintf('The name of the DTO class (e.g. <fg=yellow>%sInput</>)', Str::asClassName(Str::getRandomTerm())))
            ->addArgument('entity', InputArgument::OPTIONAL, 'The name of the entity whose fields the DTO receives (empty for none)')
            ->setHelp($this->getHelpFileContents('MakeDto.txt'))
        ;

        $inputConfig->setArgumentAsNonInteractive('entity');
    }

    public function interact(InputInterface $input, ConsoleStyle $io, Command $command): void
    {
        // without Doctrine, or without any entity, there is nothing to choose from
        if (null !== $input->getArgument('entity') || !$entities = $this->doctrineHelper->getEntitiesForAutocomplete()) {
            return;
        }

        $question = new Question($command->getDefinition()->getArgument('entity')->getDescription());
        $question->setValidator(static fn ($answer) => Validator::existsOrNull($answer, $entities));
        $question->setAutocompleterValues($entities);
        $question->setMaxAttempts(3);

        $input->setArgument('entity', $io->askQuestion($question));
    }

    public function generate(InputInterface $input, ConsoleStyle $io, Generator $generator): void
    {
        if (!$name = $input->getArgument('name')) {
            throw new RuntimeCommandException('The "name" argument is required when the command runs without asking.');
        }

        // named after what the DTO is for: the input of a controller, unless a full class name
        // such as \App\Form\Input\ProductInput puts the DTO of a form with the forms
        $dtoClassNameDetails = $generator->createClassNameDetails($name, 'Controller\\Input\\');
        $dtoClassData = ClassData::create($dtoClassNameDetails->getFullName());

        $entityClass = null;
        $mapTarget = null;
        $properties = [];

        if (null !== $entity = $input->getArgument('entity')) {
            $entityClass = $generator->createClassNameDetails($entity, 'Entity\\')->getFullName();
            $metadata = $this->doctrineHelper->isClassAMappedEntity($entityClass) ? $this->doctrineHelper->getMetadata($entityClass) : null;

            if (!$metadata instanceof ClassMetadata) {
                throw new RuntimeCommandException(\sprintf('The class "%s" is not a Doctrine entity.', $entityClass));
            }

            $properties = $this->getProperties($metadata, $dtoClassData);

            if (class_exists(Map::class)) {
                $dtoClassData->addUseStatement(Map::class);
                $dtoClassData->addUseStatement($entityClass, 'Entity');
                $mapTarget = $dtoClassData->getUseStatementShortName($entityClass);
            }
        }

        // without properties, the class shows how to constrain the first one
        if (!$properties || array_filter(array_column($properties, 'constraints'))) {
            $dtoClassData->addUseStatement([['Symfony\\Component\\Validator\\Constraints' => 'Assert']]);
        }

        $generator->generateClassFromClassData($dtoClassData, 'dto/Dto.tpl.php', [
            'properties' => $properties,
            'map_target' => $mapTarget,
        ]);

        $generator->writeChanges();

        $this->writeSuccessMessage($io);

        $nextSteps = [
            'Next:',
            \sprintf('- Add a <info>#[MapRequestPayload] %s $%s</info> argument to a controller: Symfony fills the DTO from the request and validates it', $dtoClassData->getClassName(), Str::asLowerCamelCase($dtoClassData->getClassName())),
        ];

        if (null !== $mapTarget) {
            $nextSteps[] = \sprintf('- Pass the DTO to <info>ObjectMapperInterface::map()</info> to create a new <info>%s</info>, or pass an existing one as second argument to update it', $entityClass);
        } elseif (null !== $entityClass) {
            $nextSteps[] = \sprintf('- Run <info>composer require symfony/object-mapper</info> and add <info>#[Map(target: %s::class)]</info> to the DTO to copy it onto the entity', Str::getShortClassName($entityClass));
        } else {
            $nextSteps[] = \sprintf('- Open the <info>%s</info> class and add its properties', $dtoClassNameDetails->getFullName());
        }

        $nextSteps[] = 'Find the documentation at <fg=yellow>https://symfony.com/doc/current/controller.html#mapping-request-payload</>';

        $io->text($nextSteps);
    }

    public function configureDependencies(DependencyBuilder $dependencies): void
    {
        // without Doctrine, the DTO cannot receive the fields of an entity, but the maker still works
        $dependencies->addClassDependency(
            Validation::class,
            'validator'
        );
    }

    /**
     * @param ClassMetadata<object> $metadata
     *
     * @return list<array{name: string, type: string, constraints: list<string>}>
     */
    private function getProperties(ClassMetadata $metadata, ClassData $dtoClassData): array
    {
        $properties = [];

        foreach ($metadata->fieldMappings as $fieldName => $fieldMapping) {
            // a generated identifier is not part of the input, and the fields of an embeddable belong to its own class
            if ((!$metadata->isIdentifierNatural() && \in_array($fieldName, $metadata->identifier, true)) || str_contains($fieldName, '.')) {
                continue;
            }

            $field = ClassProperty::createFromObject($fieldMapping);
            $type = null !== $field->enumType ? '\\'.$field->enumType : DoctrineHelper::getPropertyTypeForColumn($field->type);

            // a class of the global namespace, like DateTimeImmutable, keeps its leading backslash
            if (null !== $type && str_starts_with($type, '\\') && str_contains($class = substr($type, 1), '\\')) {
                $dtoClassData->addUseStatement($class);
                $type = $dtoClassData->getUseStatementShortName($class);
            }

            // every property accepts null, so that a missing value fails the validation instead of the deserialization
            $constraints = [];

            if (!$field->nullable) {
                $constraints[] = 'string' === $type ? 'Assert\\NotBlank' : 'Assert\\NotNull';
            }

            if ('string' === $type && null !== $field->length) {
                $constraints[] = \sprintf('Assert\\Length(max: %d)', $field->length);
            }

            $properties[] = [
                'name' => $fieldName,
                'type' => null === $type ? 'mixed' : '?'.$type,
                'constraints' => $constraints,
            ];
        }

        return $properties;
    }
}
