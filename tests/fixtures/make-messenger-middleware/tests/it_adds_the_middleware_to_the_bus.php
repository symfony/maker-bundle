<?php

namespace App\Tests;

use App\Middleware\CustomMiddleware;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

class GeneratedMiddlewareTest extends KernelTestCase
{
    public function testMiddlewareIsAddedToTheBus()
    {
        $tester = new CommandTester((new Application(self::bootKernel()))->find('debug:messenger'));
        $tester->execute(['--middleware' => true]);

        self::assertStringContainsString(CustomMiddleware::class, $tester->getDisplay());
    }
}
