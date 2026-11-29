<?php

/*
 * This file is part of the Symfony MakerBundle package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Bundle\MakerBundle\DependencyInjection\CompilerPass;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Tells make:messenger-middleware which message buses exist.
 */
final class MakeMessengerMiddlewarePass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('maker.maker.make_messenger_middleware')) {
            return;
        }

        $container->getDefinition('maker.maker.make_messenger_middleware')
            ->replaceArgument(0, array_keys($container->findTaggedServiceIds('messenger.bus')))
        ;
    }
}
