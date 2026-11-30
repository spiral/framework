<?php

declare(strict_types=1);

namespace Spiral\Tests\Console;

use Spiral\Tests\Console\Fixtures\TestCommand;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

final class CoreTest extends BaseTestCase
{
    public function testWelcome(): void
    {
        $core = $this->getCore($this->getStaticLocator([
            TestCommand::class,
        ]));

        self::assertSame('Hello World - 0', $core->run('test')->getOutput()->fetch());

        self::assertSame('Hello World - 1', $core->run('test')->getOutput()->fetch());
    }

    public function testStart(): void
    {
        $core = $this->getCore($this->getStaticLocator([
            TestCommand::class,
        ]));

        $output = new BufferedOutput();

        $core->start(new ArrayInput([]), $output);
        $output = $output->fetch();

        self::assertStringContainsString('Spiral Framework', $output);
        self::assertStringContainsString('Test Command', $output);
        // symfony/console 8.2 collapses test:user into the line of the test command in the listing.
        self::assertTrue($core->getApplication()->has('test:user'));
    }
}
