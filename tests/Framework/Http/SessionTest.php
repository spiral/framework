<?php

declare(strict_types=1);

namespace Spiral\Tests\Framework\Http;

use Spiral\Bootloader\Http\Exception\ContextualObjectNotFoundException;
use Spiral\Bootloader\Http\Exception\InvalidRequestScopeException;
use Spiral\Framework\Spiral;
use Spiral\Http\Config\HttpConfig;
use Spiral\Session\SessionInterface;
use Spiral\Testing\Attribute\TestScope;
use Spiral\Tests\Framework\HttpTestCase;

#[TestScope(Spiral::Http)]
final class SessionTest extends HttpTestCase
{
    public function testSetSid(): void
    {
        $this->setHttpHandler(fn(): int => ++$this->session()->getSection('cli')->value);

        $this->fakeHttp()->get('/')->assertOk()->assertBodySame('1')->assertCookieExists('sid');
    }

    public function testSessionResume(): void
    {
        $this->setHttpHandler(fn(): int => ++$this->session()->getSection('cli')->value);

        $result = $this->fakeHttp()->get('/')->assertOk()->assertBodySame('1')->assertCookieExists('sid');

        $this
            ->fakeHttp()
            ->get(uri: '/', cookies: ['sid' => $result->getCookies()['sid']])
            ->assertOk()
            ->assertBodySame('2');

        $this
            ->fakeHttp()
            ->get(uri: '/', cookies: ['sid' => $result->getCookies()['sid']])
            ->assertOk()
            ->assertBodySame('3');
    }

    public function testSessionRegenerateId(): void
    {
        $this->setHttpHandler(fn(): int => ++$this->session()->getSection('cli')->value);

        $result = $this->fakeHttp()->get('/')->assertOk()->assertBodySame('1')->assertCookieExists('sid');

        $this
            ->fakeHttp()
            ->get(uri: '/', cookies: ['sid' => $result->getCookies()['sid']])
            ->assertOk()
            ->assertBodySame('2');

        $this->setHttpHandler(function (): int {
            $this->session()->regenerateID(false);

            return ++$this->session()->getSection('cli')->value;
        });

        $newResult = $this
            ->fakeHttp()
            ->get(uri: '/', cookies: ['sid' => $result->getCookies()['sid']])
            ->assertOk()
            ->assertBodySame('3')
            ->assertCookieExists('sid');

        self::assertNotEquals($result->getCookies()['sid'], $newResult->getCookies()['sid']);
    }

    public function testDestroySession(): void
    {
        $this->setHttpHandler(fn(): int => ++$this->session()->getSection('cli')->value);

        $result = $this->fakeHttp()->get('/')->assertOk()->assertBodySame('1')->assertCookieExists('sid');

        $this
            ->fakeHttp()
            ->get(
                uri: '/',
                cookies: ['sid' => $result->getCookies()['sid']],
            )
            ->assertOk()
            ->assertBodySame('2');

        $this->setHttpHandler(function (): int|float {
            $this->session()->destroy();
            self::assertFalse($this->session()->isStarted());

            return ++$this->session()->getSection('cli')->value;
        });

        $this
            ->fakeHttp()
            ->get(uri: '/', cookies: ['sid' => $result->getCookies()['sid']])
            ->assertOk()
            ->assertBodySame('1');
    }

    public function testArraySidCookieStartsNewSession(): void
    {
        $this->setHttpHandler(fn(): int => ++$this->session()->getSection('cli')->value);

        // "Cookie: sid[]=x" is parsed by PHP into an array.
        $this
            ->fakeHttp()
            ->get(uri: '/', cookies: ['sid' => ['x']])
            ->assertOk()
            ->assertBodySame('1')
            ->assertCookieExists('sid');
    }

    public function testInvalidSessionContextException(): void
    {
        $this->getContainer()->bind(HttpConfig::class, new HttpConfig([
            'middleware' => [],
        ]));

        $this->setHttpHandler(function (): void {
            $session = $this->session();
            $session->getID();
        });

        try {
            $this->fakeHttp()->get(uri: '/')->assertOk();
        } catch (\Psr\Container\NotFoundExceptionInterface $e) {
            self::assertInstanceOf(ContextualObjectNotFoundException::class, $e);
        }
    }

    public function testSessionBindingWithoutRequest(): void
    {
        // Get a Proxy
        $session = $this->session();

        $this->expectException(InvalidRequestScopeException::class);

        $session->getID();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableMiddlewares();
    }

    private function session(): SessionInterface
    {
        return $this->getContainer()->get(SessionInterface::class);
    }
}
