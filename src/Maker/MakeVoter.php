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
use Symfony\Bundle\MakerBundle\Generator;
use Symfony\Bundle\MakerBundle\InputConfiguration;
use Symfony\Bundle\MakerBundle\Str;
use Symfony\Bundle\MakerBundle\Util\ClassSource\Model\ClassData;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Security\Core\Attribute\AsVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * @author Javier Eguiluz <javier.eguiluz@gmail.com>
 * @author Ryan Weaver <weaverryan@gmail.com>
 */
final class MakeVoter extends AbstractMaker
{
    public static function getCommandName(): string
    {
        return 'make:voter';
    }

    public static function getCommandDescription(): string
    {
        return 'Create a new security voter class';
    }

    public function configureCommand(Command $command, InputConfiguration $inputConfig): void
    {
        $command
            ->addArgument('name', InputArgument::OPTIONAL, 'The name of the security voter class (e.g. <fg=yellow>BlogPostVoter</>)')
            ->setHelp($this->getHelpFileContents('MakeVoter.txt'))
        ;
    }

    public function generate(InputInterface $input, ConsoleStyle $io, Generator $generator): void
    {
        $voterClass = \sprintf('Security\Voter\%s', $input->getArgument('name'));

        // since Symfony 8.3, the #[AsVoter] attribute turns a method into a voter
        if (class_exists(AsVoter::class)) {
            $useStatements = [
                AsVoter::class,
                TokenInterface::class,
                UserInterface::class,
                Vote::class,
            ];

            $voterClassData = ClassData::create(
                class: $voterClass,
                suffix: 'Voter',
                useStatements: $useStatements,
            );

            $generator->generateClassFromClassData(
                $voterClassData,
                'security/AsVoter.tpl.php',
                self::guessSubject($voterClassData, $generator->getRootNamespace(), $useStatements),
            );
        } else {
            $voterClassData = ClassData::create(
                class: $voterClass,
                suffix: 'Voter',
                extendsClass: Voter::class,
                useStatements: [
                    TokenInterface::class,
                    Voter::class,
                    UserInterface::class,
                    Vote::class,
                ]
            );

            $generator->generateClassFromClassData(
                $voterClassData,
                'security/Voter.tpl.php',
            );
        }

        $generator->writeChanges();

        $this->writeSuccessMessage($io);

        $io->text([
            'Next: Open your voter and add your logic.',
            'Find the documentation at <fg=yellow>https://symfony.com/doc/current/security/voters.html</>',
        ]);
    }

    public function configureDependencies(DependencyBuilder $dependencies): void
    {
        $dependencies->addClassDependency(
            Voter::class,
            'security'
        );
    }

    /**
     * Types the subject of the rules with the entity named after the voter, if there is one.
     *
     * @param list<class-string> $useStatements
     *
     * @return array{subject_type: string|null, subject_variable: string}
     */
    private static function guessSubject(ClassData $voterClassData, string $rootNamespace, array $useStatements): array
    {
        $subjectClass = \sprintf('%s\Entity\%s', $rootNamespace, $voterClassData->getClassName(withoutSuffix: true));

        // a subject typed with a class that does not exist fails the build of the container
        if (!class_exists($subjectClass)) {
            return ['subject_type' => null, 'subject_variable' => 'subject'];
        }

        $shortName = Str::getShortClassName($subjectClass);

        // an entity named like an imported class, such as Vote, keeps its full name
        if (\in_array($shortName, array_map(Str::getShortClassName(...), $useStatements), true)) {
            $subjectType = '\\'.$subjectClass;
        } else {
            $voterClassData->addUseStatement($subjectClass);
            $subjectType = $shortName;
        }

        $variable = Str::asLowerCamelCase($shortName);

        return [
            'subject_type' => $subjectType,
            // a parameter named $attribute receives the security attribute, and the rules already use $token, $vote and $user
            'subject_variable' => \in_array($variable, ['attribute', 'token', 'vote', 'user'], true) ? 'subject' : $variable,
        ];
    }
}
