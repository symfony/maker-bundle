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
use Symfony\Bundle\MakerBundle\Util\ClassSource\Model\ClassData;
use Symfony\Bundle\MakerBundle\Util\UseStatementGenerator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Messenger\Attribute\AsMessageMiddleware;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;

/**
 * @author Imad ZAIRIG <imadzairig@gmail.com>
 *
 * @internal
 */
final class MakeMessengerMiddleware extends AbstractMaker
{
    private const ALL_BUSES = '*';

    /**
     * @param string[] $busIds
     */
    public function __construct(
        private readonly array $busIds = [],
    ) {
    }

    public static function getCommandName(): string
    {
        return 'make:messenger-middleware';
    }

    public static function getCommandDescription(): string
    {
        return 'Create a new messenger middleware';
    }

    public function configureCommand(Command $command, InputConfiguration $inputConfig): void
    {
        $command
            ->addArgument('name', InputArgument::OPTIONAL, 'The name of the middleware class (e.g. <fg=yellow>CustomMiddleware</>)')
            ->addOption('bus', null, InputOption::VALUE_REQUIRED, 'The bus to add the middleware to (e.g. <fg=yellow>messenger.bus.default</>), or <fg=yellow>*</> for all of them')
            ->setHelp($this->getHelpFileContents('MakeMiddleware.txt'))
        ;
    }

    public function interact(InputInterface $input, ConsoleStyle $io, Command $command): void
    {
        // with a single bus, its id and "*" add the middleware to the same bus
        if ($input->getOption('bus') || !self::isMiddlewareAttributeSupported() || \count($this->busIds) < 2) {
            return;
        }

        $input->setOption('bus', $io->choice(
            'Which bus do you want to add the middleware to? (<fg=yellow>*</> for all of them)',
            [self::ALL_BUSES, ...$this->busIds],
            self::ALL_BUSES
        ));
    }

    public function generate(InputInterface $input, ConsoleStyle $io, Generator $generator): void
    {
        $bus = $input->getOption('bus') ?: null;

        if (!self::isMiddlewareAttributeSupported()) {
            if (null !== $bus) {
                throw new RuntimeCommandException('The "--bus" option requires symfony/messenger 8.2 or higher, which provides the #[AsMessageMiddleware] attribute.');
            }
        } else {
            $bus ??= self::ALL_BUSES;

            // an attribute that names an unknown bus would prevent the container from compiling
            if (self::ALL_BUSES !== $bus && !\in_array($bus, $this->busIds, true)) {
                $errorMessage = $this->busIds
                    ? \sprintf('The bus "%s" does not exist. Use "*" for all the buses, or one of: "%s".', $bus, implode('", "', $this->busIds))
                    : \sprintf('The bus "%s" does not exist. Use "*" for all the buses.', $bus);

                throw new RuntimeCommandException($errorMessage);
            }
        }

        $middlewareClassNameDetails = $generator->createClassNameDetails(
            $input->getArgument('name'),
            'Middleware\\',
            'Middleware'
        );

        $useStatements = new UseStatementGenerator([
            Envelope::class,
            MiddlewareInterface::class,
            StackInterface::class,
        ]);

        if (null !== $bus) {
            $useStatements->addUseStatement(AsMessageMiddleware::class);
        }

        $generator->generateClass(
            $middlewareClassNameDetails->getFullName(),
            'middleware/Middleware.tpl.php',
            [
                // applies the "generate_final_classes" config to the class declaration
                'class_data' => ClassData::create('\\'.$middlewareClassNameDetails->getFullName()),
                'use_statements' => $useStatements,
                'bus' => $bus,
            ]
        );

        $generator->writeChanges();

        $this->writeSuccessMessage($io);

        $io->text([
            'Next:',
            \sprintf('- Open the <info>%s</info> class and add the code you need', $middlewareClassNameDetails->getFullName()),
            match ($bus) {
                null => '- Add the middleware to your <info>config/packages/messenger.yaml</info> file',
                self::ALL_BUSES => '- The middleware is added to all the buses: change its <info>#[AsMessageMiddleware]</info> attribute to select a bus or a position',
                default => \sprintf('- The middleware is added to the <info>%s</info> bus: change its <info>#[AsMessageMiddleware]</info> attribute to select a position', $bus),
            },
            'Find the documentation at <fg=yellow>https://symfony.com/doc/current/messenger.html#middleware</>',
        ]);
    }

    public function configureDependencies(DependencyBuilder $dependencies): void
    {
        $dependencies->addClassDependency(
            MessageBusInterface::class,
            'messenger'
        );
    }

    /**
     * Since Symfony 8.2, a middleware adds itself to a bus with the #[AsMessageMiddleware] attribute.
     */
    private static function isMiddlewareAttributeSupported(): bool
    {
        return class_exists(AsMessageMiddleware::class);
    }
}
