<?php

declare(strict_types=1);

namespace Spiral\Tests\Core\Internal\Actor;

use PHPUnit\Framework\TestCase;
use Spiral\Core\Container;
use Spiral\Core\Internal\Actor;

final class ResolveTypeTest extends TestCase
{
    public function testReturnsClassOfResolvedSingleton(): void
    {
        $container = new Container();
        $container->bindSingleton('foo', static fn(): \stdClass => new \stdClass());
        $container->get('foo');
        $actor = (fn(): Actor => $this->actor)->call($container);

        $type = $actor->resolveType('foo', singleton: $singleton);

        self::assertInstanceOf(\stdClass::class, $singleton);
        self::assertSame(\stdClass::class, $type);
    }
}
