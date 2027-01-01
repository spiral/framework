<?php

declare(strict_types=1);

namespace Spiral\Tests\Cookies;

use Defuse\Crypto\Key;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Spiral\Cookies\Config\CookiesConfig;
use Spiral\Cookies\CookieQueue;
use Spiral\Cookies\Middleware\CookiesMiddleware;
use Spiral\Core\Container;
use Spiral\Core\Options;
use Spiral\Encrypter\Config\EncrypterConfig;
use Spiral\Encrypter\Encrypter;
use Spiral\Encrypter\EncrypterFactory;
use Spiral\Encrypter\EncrypterInterface;
use Spiral\Encrypter\EncryptionInterface;
use Spiral\Http\Config\HttpConfig;
use Spiral\Http\Http;
use Spiral\Http\Pipeline;

final class CookiesTest extends TestCase
{
    private Container $container;

    public function testCookieQueueInRequestAttribute(): void
    {
        $core = $this->httpCore([CookiesMiddleware::class]);
        $core->setHandler(static function (ServerRequestInterface $r): string {
            self::assertInstanceOf(CookieQueue::class, $r->getAttribute(CookieQueue::ATTRIBUTE));
            return 'all good';
        });

        $response = $this->get($core, '/');
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('all good', (string) $response->getBody());
    }

    public function testSetEncryptedCookie(): void
    {
        $core = $this->httpCore([CookiesMiddleware::class]);
        $core->setHandler(static function (ServerRequestInterface $r): string {
            $r->getAttribute(CookieQueue::ATTRIBUTE)->set('name', 'value');

            return 'all good';
        });

        $response = $this->get($core, '/');
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('all good', (string) $response->getBody());

        $cookies = $this->fetchCookies($response);
        self::assertArrayHasKey('name', $cookies);
        self::assertSame('value', $this->container->get(EncrypterInterface::class)->decrypt($cookies['name']));
    }

    public function testSetNotProtectedCookie(): void
    {
        $core = $this->httpCore([CookiesMiddleware::class]);
        $core->setHandler(static function (ServerRequestInterface $r): string {
            $r->getAttribute(CookieQueue::ATTRIBUTE)->set('PHPSESSID', 'value');

            return 'all good';
        });

        $response = $this->get($core, '/');
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('all good', (string) $response->getBody());

        $cookies = $this->fetchCookies($response);
        self::assertArrayHasKey('PHPSESSID', $cookies);
        self::assertSame('value', $cookies['PHPSESSID']);
    }

    public function testDecrypt(): void
    {
        $core = $this->httpCore([CookiesMiddleware::class]);
        $core->setHandler(static fn(ServerRequestInterface $r) => $r->getCookieParams()['name']);

        $value = $this->container->get(EncrypterInterface::class)->encrypt('cookie-value');

        $response = $this->get($core, '/', [], [], ['name' => $value]);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('cookie-value', (string) $response->getBody());
    }

    public function testDecryptArray(): void
    {
        $core = $this->httpCore([CookiesMiddleware::class]);
        $core->setHandler(static fn(ServerRequestInterface $r) => $r->getCookieParams()['name'][0]);

        $value[] = $this->container->get(EncrypterInterface::class)->encrypt('cookie-value');

        $response = $this->get($core, '/', [], [], ['name' => $value]);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('cookie-value', (string) $response->getBody());
    }

    public function testDecryptBroken(): void
    {
        $core = $this->httpCore([CookiesMiddleware::class]);
        $core->setHandler(static fn(ServerRequestInterface $r) => $r->getCookieParams()['name']);

        $value = $this->container->get(EncrypterInterface::class)->encrypt('cookie-value') . 'BROKEN';

        $response = $this->get($core, '/', [], [], ['name' => $value]);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('', (string) $response->getBody());
    }

    public function testDecryptNumericName(): void
    {
        $core = $this->httpCore([CookiesMiddleware::class]);
        $core->setHandler(static fn(ServerRequestInterface $r) => $r->getCookieParams()[123]);

        $value = $this->container->get(EncrypterInterface::class)->encrypt('cookie-value');

        $response = $this->get($core, '/', [], [], ['123' => $value]);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('cookie-value', (string) $response->getBody());
    }

    public function testNumericNameBroken(): void
    {
        $core = $this->httpCore([CookiesMiddleware::class]);
        $core->setHandler(static fn(ServerRequestInterface $r): string => \json_encode($r->getCookieParams()));

        $response = $this->get($core, '/', [], [], ['1' => 'x', 'name' => 'y']);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"1":null,"name":null}', (string) $response->getBody());
    }

    public function testGetUnprotectedNumericName(): void
    {
        $this->container->bind(CookiesConfig::class, new CookiesConfig([
            'domain'   => '.%s',
            'method'   => CookiesConfig::COOKIE_UNPROTECTED,
            'excluded' => ['PHPSESSID', 'csrf-token'],
        ]));

        $core = $this->httpCore([CookiesMiddleware::class]);
        $core->setHandler(static fn(ServerRequestInterface $r) => $r->getCookieParams()[42]);

        $response = $this->get($core, '/', [], [], ['42' => 'cookie-value']);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('cookie-value', (string) $response->getBody());
    }

    public function testDelete(): void
    {
        $core = $this->httpCore([CookiesMiddleware::class]);
        $core->setHandler(static function (ServerRequestInterface $r): string {
            $r->getAttribute(CookieQueue::ATTRIBUTE)->set('name', 'value');
            $r->getAttribute(CookieQueue::ATTRIBUTE)->delete('name');

            return 'all good';
        });

        $response = $this->get($core, '/');
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('all good', (string) $response->getBody());

        $cookies = $this->fetchCookies($response);
        self::assertArrayHasKey('name', $cookies);
        self::assertSame('', $cookies['name']);
    }

    public function testUnprotected(): void
    {
        $this->container->bind(CookiesConfig::class, new CookiesConfig([
            'domain'   => '.%s',
            'method'   => CookiesConfig::COOKIE_UNPROTECTED,
            'excluded' => ['PHPSESSID', 'csrf-token'],
        ]));

        $core = $this->httpCore([CookiesMiddleware::class]);
        $core->setHandler(static function (ServerRequestInterface $r): string {
            $r->getAttribute(CookieQueue::ATTRIBUTE)->set('name', 'value');

            return 'all good';
        });

        $response = $this->get($core, '/');
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('all good', (string) $response->getBody());

        $cookies = $this->fetchCookies($response);
        self::assertArrayHasKey('name', $cookies);
        self::assertSame('value', $cookies['name']);
    }

    public function testGetUnprotected(): void
    {
        $this->container->bind(CookiesConfig::class, new CookiesConfig([
            'domain'   => '.%s',
            'method'   => CookiesConfig::COOKIE_UNPROTECTED,
            'excluded' => ['PHPSESSID', 'csrf-token'],
        ]));

        $core = $this->httpCore([CookiesMiddleware::class]);
        $core->setHandler(static fn(ServerRequestInterface $r) => $r->getCookieParams()['name']);

        $value = 'cookie-value';

        $response = $this->get($core, '/', [], [], ['name' => $value]);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('cookie-value', (string) $response->getBody());
    }

    public function testHMAC(): void
    {
        $this->container->bind(CookiesConfig::class, new CookiesConfig([
            'domain'   => '.%s',
            'method'   => CookiesConfig::COOKIE_HMAC,
            'excluded' => ['PHPSESSID', 'csrf-token'],
        ]));

        $core = $this->httpCore([CookiesMiddleware::class]);
        $core->setHandler(static function (ServerRequestInterface $r): string {
            $r->getAttribute(CookieQueue::ATTRIBUTE)->set('name', 'value');

            return 'all good';
        });

        $response = $this->get($core, '/');
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('all good', (string) $response->getBody());

        $cookies = $this->fetchCookies($response);
        self::assertArrayHasKey('name', $cookies);

        $core->setHandler(static fn($r) => $r->getCookieParams()['name']);

        $response = $this->get($core, '/', [], [], $cookies);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('value', (string) $response->getBody());
    }

    protected function setUp(): void
    {
        $options = new Options();
        $options->checkScope = false;
        $this->container = new Container(options: $options);
        $this->container->bind(CookiesConfig::class, new CookiesConfig([
            'domain'   => '.%s',
            'method'   => CookiesConfig::COOKIE_ENCRYPT,
            'excluded' => ['PHPSESSID', 'csrf-token'],
        ]));

        $this->container->bind(
            EncrypterFactory::class,
            new EncrypterFactory(new EncrypterConfig([
                'key' => Key::createNewRandomKey()->saveToAsciiSafeString(),
            ])),
        );

        $this->container->bind(EncryptionInterface::class, EncrypterFactory::class);
        $this->container->bind(EncrypterInterface::class, Encrypter::class);
    }

    private function httpCore(array $middleware = []): Http
    {
        $config = new HttpConfig([
            'basePath'   => '/',
            'headers'    => [
                'Content-Type' => 'text/html; charset=UTF-8',
            ],
            'middleware' => $middleware,
        ]);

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

    private function fetchCookies(ResponseInterface $response): array
    {
        $result = [];

        foreach ($response->getHeaders() as $line) {
            $cookie = \explode('=', \implode('', $line));
            $result[$cookie[0]] = \rawurldecode(\substr(
                $cookie[1],
                0,
                (int) \strpos($cookie[1], ';'),
            ));
        }

        return $result;
    }
}
