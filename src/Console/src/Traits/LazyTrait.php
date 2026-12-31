<?php

declare(strict_types=1);

namespace Spiral\Console\Traits;

use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Spiral\Console\Command as SpiralCommand;
use Spiral\Core\CoreInterceptorInterface;
use Spiral\Interceptors\InterceptorInterface;
use Symfony\Component\Console\Command\Command as SymfonyCommand;
use Symfony\Component\Console\Command\LazyCommand;

trait LazyTrait
{
    private ContainerInterface $container;

    /** @var array<class-string<CoreInterceptorInterface|InterceptorInterface>> */
    private array $interceptors = [];

    private ?EventDispatcherInterface $dispatcher = null;

    /**
     * Check if command can be lazy-loaded.
     *
     * @param class-string $class
     */
    private function supportsLazyLoading(string $class): bool
    {
        return \is_subclass_of($class, SpiralCommand::class)
            && \defined(\sprintf('%s::%s', $class, 'NAME'));
    }

    /**
     * Wrap given command into LazyCommand which will be executed only on run.
     *
     * @param class-string<SpiralCommand> $class
     */
    private function createLazyCommand(string $class): LazyCommand
    {
        /** @psalm-suppress InaccessibleClassConstant Psalm misses that defined() in supportsLazyLoading() is true only for a public NAME */
        $name = $class::NAME;
        /** @psalm-suppress InaccessibleClassConstant Psalm misses that defined() is true only for a public DESCRIPTION */
        $description = \defined(\sprintf('%s::%s', $class, 'DESCRIPTION')) ? $class::DESCRIPTION : '';

        return new LazyCommand(
            $name,
            [],
            $description,
            false,
            function () use ($class): SymfonyCommand {
                /** @var SpiralCommand $command */
                $command = $this->container->get($class);

                $command->setContainer($this->container);
                $command->setInterceptors($this->interceptors);

                if ($this->dispatcher !== null) {
                    $command->setEventDispatcher($this->dispatcher);
                }

                return $command;
            },
        );
    }
}
