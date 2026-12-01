<?php

/*
 * This file is part of the Symfony MakerBundle package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Bundle\MakerBundle\Tests\Test;

use PHPUnit\Framework\TestCase;
use Symfony\Bundle\MakerBundle\Test\MakerTestKernel;

class MakerTestKernelTest extends TestCase
{
    public function testKernelsShareTheirContainer()
    {
        $kernel = new MakerTestKernel('dev', true);
        $kernel->boot();

        $otherKernel = new MakerTestKernel('dev', true);
        $otherKernel->boot();

        // the second kernel loads the container that the first one compiled
        $this->assertSame($kernel->getCacheDir(), $otherKernel->getCacheDir());
        $this->assertSame($kernel->getContainer()::class, $otherKernel->getContainer()::class);
        // but each kernel has its own services
        $this->assertNotSame($kernel->getContainer(), $otherKernel->getContainer());

        $kernel->shutdown();
        $otherKernel->shutdown();
    }
}
