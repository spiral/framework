<?php

declare(strict_types=1);

namespace Spiral\Tests\Views;

use PHPUnit\Framework\TestCase;
use Spiral\Core\Container;
use Spiral\Views\Engine\Native\NativeEngine;
use Spiral\Views\Exception\EngineException;
use Spiral\Views\Exception\RenderException;
use Spiral\Views\ViewContext;
use Spiral\Views\ViewInterface;
use Spiral\Views\ViewLoader;

final class NativeTest extends TestCase
{
    public function testGet(): void
    {
        $loader = new ViewLoader([
            'default' => __DIR__ . '/fixtures/default',
            'other'   => __DIR__ . '/fixtures/other',
        ]);

        $loader = $loader->withExtension('php');

        $engine = new NativeEngine(new Container());
        $engine = $engine->withLoader($loader);

        $engine->reset('other:view', new ViewContext());
        $engine->compile('other:view', new ViewContext());
        $view = $engine->get('other:view', $ctx = new ViewContext());

        self::assertSame('other world', $view->render([]));
    }

    public function testGetNoLoader(): void
    {
        $this->expectException(EngineException::class);

        $engine = new NativeEngine(new Container());
        $engine->get('other:view', new ViewContext());
    }

    public function testRenderWithValue(): void
    {
        $loader = new ViewLoader([
            'default' => __DIR__ . '/fixtures/default',
            'other'   => __DIR__ . '/fixtures/other',

        ]);

        $loader = $loader->withExtension('php');

        $engine = new NativeEngine(new Container());
        $engine = $engine->withLoader($loader);

        $view = $engine->get('other:var', $ctx = new ViewContext());
        self::assertSame('hello', $view->render(['value' => 'hello']));
    }

    public function testRenderException(): void
    {
        $this->expectException(RenderException::class);

        $loader = new ViewLoader([
            'default' => __DIR__ . '/fixtures/default',
            'other'   => __DIR__ . '/fixtures/other',

        ]);

        $loader = $loader->withExtension('php');

        $engine = new NativeEngine(new Container());
        $engine = $engine->withLoader($loader);

        $view = $engine->get('other:var', $ctx = new ViewContext());

        self::renderThrowingOnWarnings($view);
    }

    public function testRenderBufferWithValue(): void
    {
        $loader = new ViewLoader([
            'default' => __DIR__ . '/fixtures/default',
            'other'   => __DIR__ . '/fixtures/other',

        ]);

        $loader = $loader->withExtension('php');

        $engine = new NativeEngine(new Container());
        $engine = $engine->withLoader($loader);

        $view = $engine->get('other:buf', $ctx = new ViewContext());
        self::assertSame('', $view->render(['value' => 'hello']));
    }

    public function testRenderBufferException(): void
    {
        $this->expectException(RenderException::class);

        $loader = new ViewLoader([
            'default' => __DIR__ . '/fixtures/default',
            'other'   => __DIR__ . '/fixtures/other',

        ]);

        $loader = $loader->withExtension('php');

        $engine = new NativeEngine(new Container());
        $engine = $engine->withLoader($loader);

        $view = $engine->get('other:buf', $ctx = new ViewContext());

        self::renderThrowingOnWarnings($view);
    }

    /**
     * The fixture fails on an undefined variable only under a handler that throws on warnings:
     * install one here instead of relying on a test that ran earlier.
     */
    private static function renderThrowingOnWarnings(ViewInterface $view): void
    {
        \set_error_handler(static fn(int $code, string $message, string $file, int $line): never
            => throw new \ErrorException($message, 0, $code, $file, $line));
        try {
            $view->render([]);
        } finally {
            \restore_error_handler();
        }
    }
}
