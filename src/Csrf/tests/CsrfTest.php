<?php

declare(strict_types=1);

namespace Spiral\Tests\Csrf;

use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Spiral\Core\Container;
use Spiral\Core\Options;
use Spiral\Csrf\Config\CsrfConfig;
use Spiral\Csrf\Middleware\CsrfFirewall;
use Spiral\Csrf\Middleware\CsrfMiddleware;
use Spiral\Csrf\Middleware\StrictCsrfFirewall;
use Spiral\Http\Config\HttpConfig;
use Spiral\Http\Http;
use Spiral\Http\Pipeline;
use Spiral\Telemetry\NullTracer;
use Spiral\Telemetry\TracerInterface;

final class CsrfTest extends TestCase
{
    private Container $container;

    public function testGet(): void
    {
        $core = $this->httpCore([CsrfMiddleware::class]);
        $core->setHandler(
            static fn($r) => $r->getAttribute(CsrfMiddleware::ATTRIBUTE),
        );

        $response = $this->get($core, '/');
        self::assertSame(200, $response->getStatusCode());

        $cookies = $this->fetchCookies($response);

        self::assertArrayHasKey('csrf-token', $cookies);
        self::assertSame($cookies['csrf-token'], (string) $response->getBody());
    }

    public function testCookieHasDefaultPath(): void
    {
        $core = $this->httpCore([CsrfMiddleware::class]);
        $core->setHandler(
            static fn($r) => $r->getAttribute(CsrfMiddleware::ATTRIBUTE),
        );

        $response = $this->get($core, '/feature/123');
        self::assertSame(200, $response->getStatusCode());

        self::assertStringContainsString('Path=/', $this->fetchSetCookie($response, 'csrf-token'));
    }

    public function testCookiePathIsConfigurable(): void
    {
        $this->container->bind(
            CsrfConfig::class,
            new CsrfConfig(
                [
                    'cookie'   => 'csrf-token',
                    'length'   => 16,
                    'lifetime' => 86400,
                    'path'     => '/admin',
                ],
            ),
        );

        $core = $this->httpCore([CsrfMiddleware::class]);
        $core->setHandler(
            static fn($r) => $r->getAttribute(CsrfMiddleware::ATTRIBUTE),
        );

        $response = $this->get($core, '/admin/dashboard');
        self::assertSame(200, $response->getStatusCode());

        self::assertStringContainsString('Path=/admin', $this->fetchSetCookie($response, 'csrf-token'));
    }

    public function testEmptyConfiguredPathStillEmitsPathAttribute(): void
    {
        $this->container->bind(
            CsrfConfig::class,
            new CsrfConfig(
                [
                    'cookie'   => 'csrf-token',
                    'length'   => 16,
                    'lifetime' => 86400,
                    'path'     => '',
                ],
            ),
        );

        $core = $this->httpCore([CsrfMiddleware::class]);
        $core->setHandler(
            static fn($r) => $r->getAttribute(CsrfMiddleware::ATTRIBUTE),
        );

        $response = $this->get($core, '/feature/123');
        self::assertSame(200, $response->getStatusCode());

        self::assertStringContainsString('Path=/', $this->fetchSetCookie($response, 'csrf-token'));
    }

    public function testLengthException(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->container->bind(
            CsrfConfig::class,
            new CsrfConfig(
                [
                    'cookie'   => 'csrf-token',
                    'length'   => 0,
                    'lifetime' => 86400,
                ],
            ),
        );

        $core = $this->httpCore([CsrfMiddleware::class]);
        $core->setHandler(
            static fn(): string => 'all good',
        );

        $this->get($core, '/');
    }

    public function testPostForbidden(): void
    {
        $core = $this->httpCore([CsrfMiddleware::class, CsrfFirewall::class]);
        $core->setHandler(
            static fn(): string => 'all good',
        );

        $response = $this->post($core, '/');
        self::assertSame(412, $response->getStatusCode());
    }

    public function testLogicException(): void
    {
        $this->expectException(\LogicException::class);
        $core = $this->httpCore([CsrfFirewall::class]);
        $core->setHandler(
            static fn(): string => 'all good',
        );

        $this->post($core, '/');
    }

    public function testPostOK(): void
    {
        $core = $this->httpCore([CsrfMiddleware::class, CsrfFirewall::class]);
        $core->setHandler(
            static fn(): string => 'all good',
        );

        $response = $this->get($core, '/');
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('all good', (string) $response->getBody());

        $cookies = $this->fetchCookies($response);

        $response = $this->post($core, '/', [], [], ['csrf-token' => $cookies['csrf-token']]);

        self::assertSame(412, $response->getStatusCode());

        $response = $this->post(
            $core,
            '/',
            [
                'csrf-token' => $cookies['csrf-token'],
            ],
            [],
            ['csrf-token' => $cookies['csrf-token']],
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('all good', (string) $response->getBody());
    }

    public function testHeaderOK(): void
    {
        $core = $this->httpCore([CsrfMiddleware::class, CsrfFirewall::class]);
        $core->setHandler(
            static fn(): string => 'all good',
        );

        $response = $this->get($core, '/');
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('all good', (string) $response->getBody());

        $cookies = $this->fetchCookies($response);

        $response = $this->post($core, '/', [], [], ['csrf-token' => $cookies['csrf-token']]);

        self::assertSame(412, $response->getStatusCode());

        $response = $this->post(
            $core,
            '/',
            [],
            [
                'X-CSRF-Token' => $cookies['csrf-token'],
            ],
            ['csrf-token' => $cookies['csrf-token']],
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('all good', (string) $response->getBody());
    }

    public function testHeaderOKStrict(): void
    {
        $core = $this->httpCore([CsrfMiddleware::class, StrictCsrfFirewall::class]);
        $core->setHandler(
            static fn(): string => 'all good',
        );

        $response = $this->get($core, '/');
        self::assertSame(412, $response->getStatusCode());

        $cookies = $this->fetchCookies($response);

        $response = $this->get($core, '/', [], [], ['csrf-token' => $cookies['csrf-token']]);

        self::assertSame(412, $response->getStatusCode());

        $response = $this->get(
            $core,
            '/',
            [],
            [
                'X-CSRF-Token' => $cookies['csrf-token'],
            ],
            ['csrf-token' => $cookies['csrf-token']],
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('all good', (string) $response->getBody());
    }

    public function testArrayTokenCookieIsReplaced(): void
    {
        $core = $this->httpCore([CsrfMiddleware::class, CsrfFirewall::class]);
        $core->setHandler(
            static fn(): string => 'all good',
        );

        // "Cookie: csrf-token[]=x" as PHP parses it
        $response = $this->post($core, '/', [], ['X-CSRF-Token' => 'x'], ['csrf-token' => ['x']]);

        self::assertSame(412, $response->getStatusCode());
        $this->assertFreshTokenCookie($response);
    }

    public function testKeyedArrayTokenCookieIsReplaced(): void
    {
        $core = $this->httpCore([CsrfMiddleware::class, StrictCsrfFirewall::class]);
        $core->setHandler(
            static fn(): string => 'all good',
        );

        // "Cookie: csrf-token[a]=x" as PHP parses it
        $response = $this->get($core, '/', [], ['X-CSRF-Token' => 'x'], ['csrf-token' => ['a' => 'x']]);

        self::assertSame(412, $response->getStatusCode());
        $this->assertFreshTokenCookie($response);
    }

    public function testEmptyTokenCookieIsReplaced(): void
    {
        $core = $this->httpCore([CsrfMiddleware::class, CsrfFirewall::class]);
        $core->setHandler(
            static fn($r) => $r->getAttribute(CsrfMiddleware::ATTRIBUTE),
        );

        $response = $this->get($core, '/', [], [], ['csrf-token' => '']);

        self::assertSame(200, $response->getStatusCode());
        $cookies = $this->assertFreshTokenCookie($response);
        self::assertSame($cookies['csrf-token'], (string) $response->getBody());

        $response = $this->post($core, '/', [], [], ['csrf-token' => '']);
        self::assertSame(412, $response->getStatusCode());
    }

    public function testZeroTokenCookieIsKept(): void
    {
        $core = $this->httpCore([CsrfMiddleware::class, CsrfFirewall::class]);
        $core->setHandler(
            static fn(): string => 'all good',
        );

        // "0" is a non-empty string: kept as the token, not treated as a missing attribute
        $response = $this->get($core, '/', [], [], ['csrf-token' => '0']);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('', $this->fetchSetCookie($response, 'csrf-token'));

        $response = $this->post($core, '/', [], [], ['csrf-token' => '0']);
        self::assertSame(412, $response->getStatusCode());
    }

    protected function setUp(): void
    {
        $options = new Options();
        $options->checkScope = false;
        $this->container = new Container(options: $options);
        $this->container->bind(
            CsrfConfig::class,
            new CsrfConfig(
                [
                    'cookie'   => 'csrf-token',
                    'length'   => 16,
                    'lifetime' => 86400,
                ],
            ),
        );

        $this->container->bind(TracerInterface::class, new NullTracer($this->container));
        $this->container->bind(
            ResponseFactoryInterface::class,
            new TestResponseFactory(new HttpConfig(['headers' => []])),
        );
    }

    private function httpCore(array $middleware = []): Http
    {
        $config = new HttpConfig(
            [
                'basePath'   => '/',
                'headers'    => [
                    'Content-Type' => 'text/html; charset=UTF-8',
                ],
                'middleware' => $middleware,
            ],
        );

        return new Http(
            $config,
            new Pipeline($this->container),
            new TestResponseFactory($config),
            $this->container,
        );
    }

    private function get(
        Http $core,
        string $uri,
        array $query = [],
        array $headers = [],
        array $cookies = [],
    ): ResponseInterface {
        return $core->handle($this->request($uri, 'GET', $query, $headers, $cookies));
    }

    private function post(
        Http $core,
        string $uri,
        array $data = [],
        array $headers = [],
        array $cookies = [],
    ): ResponseInterface {
        return $core->handle($this->request($uri, 'POST', [], $headers, $cookies)->withParsedBody($data));
    }

    private function request(
        string $uri,
        string $method,
        array $query = [],
        array $headers = [],
        array $cookies = [],
    ): ServerRequest {
        $request = new ServerRequest($method, $uri, $headers, 'php://input');

        return $request
            ->withQueryParams($query)
            ->withCookieParams($cookies);
    }

    private function fetchSetCookie(ResponseInterface $response, string $name): string
    {
        foreach ($response->getHeader('Set-Cookie') as $headerLine) {
            if (\str_starts_with($headerLine, $name . '=')) {
                return $headerLine;
            }
        }

        return '';
    }

    private function assertFreshTokenCookie(ResponseInterface $response): array
    {
        $cookies = $this->fetchCookies($response);
        self::assertArrayHasKey('csrf-token', $cookies);
        self::assertSame(16, \strlen($cookies['csrf-token']));

        return $cookies;
    }

    private function fetchCookies(ResponseInterface $response): array
    {
        $result = [];

        foreach ($response->getHeaders() as $header) {
            foreach ($header as $headerLine) {
                $chunk = \explode(';', $headerLine);
                if (!\str_contains($chunk[0], '=')) {
                    continue;
                }

                $cookie = \explode('=', $chunk[0]);
                $result[$cookie[0]] = \rawurldecode($cookie[1]);
            }
        }

        return $result;
    }
}
